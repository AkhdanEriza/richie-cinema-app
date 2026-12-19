<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Exceptions\PendingBookingLimitReached;
use App\Exceptions\SeatUnavailable;
use App\Exceptions\ShowtimeBookingClosed;
use App\Http\Resources\ShowtimeResource;
use App\Logging\OperationalLogger;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use App\Rules\SeatLabel;
use App\Support\AuditLogger;
use App\Support\ShortCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class HoldSeats
{
    private const int MAX_CODE_ATTEMPTS = 5;

    public function __construct(
        private readonly ExpireBookings $expireBookings,
        private readonly AuditLogger $auditLogger,
        private readonly OperationalLogger $operationalLogger,
    ) {}

    /**
     * @param  list<string>  $rawLabels
     */
    public function handle(User $user, string $showtimeUlid, array $rawLabels, ?Request $request = null): HoldSeatsResult
    {
        $labels = $this->normalizeAndValidateLabels($rawLabels);
        $sortedLabels = $labels;
        sort($sortedLabels, SORT_NATURAL);

        $showtime = Showtime::withTrashed()
            ->where('ulid', $showtimeUlid)
            ->with([
                'film' => static fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'deleted_at']),
                'cinema' => static fn (BelongsTo $query) => $query->select(['id', 'is_enabled']),
            ])
            ->first();

        if ($showtime === null) {
            throw (new ModelNotFoundException)->setModel(Showtime::class, [$showtimeUlid]);
        }

        try {
            $result = DB::transaction(
                fn (): HoldSeatsResult => $this->holdWithinTransaction($user, $showtime, $labels),
                3,
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->isConstraintViolation($exception, 'bookings_user_id_showtime_id_is_pending_unique')) {
                throw $exception;
            }

            $existing = $this->findActivePendingBooking($user->id, $showtime->id, CarbonImmutable::now('UTC'));

            if ($existing === null) {
                throw $exception;
            }

            $result = new HoldSeatsResult($existing, reusedExisting: true);
        } catch (QueryException $exception) {
            if ($this->isDeadlockException($exception)) {
                $this->operationalLogger->record(OperationalEvent::DatabaseDeadlockRetriesExceeded, [
                    'action' => self::class,
                    'showtime_ulid' => $showtime->ulid,
                    'user_ulid' => $user->ulid,
                ]);
            }

            throw $exception;
        }

        if (! $result->reusedExisting) {
            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.booking_created',
                actor: $user,
                subjectType: Booking::class,
                subjectId: $result->booking->id,
                cinemaId: $result->booking->cinema_id,
                request: $request,
                metadata: [
                    'booking_ulid' => $result->booking->ulid,
                    'showtime_ulid' => $showtime->ulid,
                    'seats' => $sortedLabels,
                    'seat_count' => $result->booking->seat_count,
                    'total_amount' => $result->booking->total_amount,
                ],
            );

            Log::info('booking.seats_held', [
                'booking_ulid' => $result->booking->ulid,
                'showtime_ulid' => $showtime->ulid,
                'seat_count' => $result->booking->seat_count,
            ]);
        }

        return $result;
    }

    /**
     * @param  list<string>  $labels
     */
    private function holdWithinTransaction(User $user, Showtime $showtime, array $labels): HoldSeatsResult
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $closeMinutes = (int) config('richie_cinema.booking_close_minutes_before', 10);

        $film = $showtime->film;
        $cinema = $showtime->cinema;

        if ($showtime->trashed() || $film === null || $film->trashed() || $cinema === null || ! $cinema->is_enabled) {
            throw ShowtimeBookingClosed::closed($closeMinutes, $showtime->ulid, showtimeDeleted: true);
        }

        // Lock the user row first so concurrent holds across different showtimes serialize the OD-36 pending limit.
        DB::table('users')
            ->where('id', $user->id)
            ->lockForUpdate()
            ->first(['id']);

        // Step 0: reuse own non-expired pending booking for this showtime, or lazily expire it.
        $existingOwn = Booking::query()
            ->where('user_id', $user->id)
            ->where('showtime_id', $showtime->id)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('is_pending', 1)
            ->first();

        if ($existingOwn !== null) {
            if ($existingOwn->expires_at->gt($nowUtc)) {
                return new HoldSeatsResult($existingOwn, reusedExisting: true);
            }

            $this->expireBookings->expireBooking($existingOwn->id, $nowUtc);
        }

        // Step 1: ensure showtime is still open (BR-10) and user is below pending limit (OD-36).
        if (! ShowtimeResource::isBookable($showtime->starts_at, $nowUtc)) {
            throw ShowtimeBookingClosed::closed($closeMinutes, $showtime->ulid, showtimeDeleted: false);
        }

        $overdueOwnIds = Booking::query()
            ->where('user_id', $user->id)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('is_pending', 1)
            ->where('expires_at', '<=', $nowUtc)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        foreach ($overdueOwnIds as $overdueId) {
            $this->expireBookings->expireBooking((int) $overdueId, $nowUtc);
        }

        $maxPending = (int) config('richie_cinema.max_pending_bookings_per_user', 3);
        $activePendingCount = Booking::query()
            ->where('user_id', $user->id)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('is_pending', 1)
            ->where('expires_at', '>', $nowUtc)
            ->count();

        if ($activePendingCount >= $maxPending) {
            throw PendingBookingLimitReached::forLimit($maxPending, $showtime->ulid);
        }

        // Step 2: map labels to active seats in this studio and sort ascending by seat ID (ES-DB-22).
        [$matchedSeats, $seatIdToLabel] = $this->resolveActiveSeats($showtime->studio_id, $labels);
        $seatIds = array_keys($seatIdToLabel);

        // Step 3: release expired claims on target seats and fail if any claim is still active.
        $this->releaseExpiredOrFailOnConflicts($showtime, $seatIds, $seatIdToLabel, $nowUtc);

        // Step 4: insert booking with server-computed snapshot pricing and hold expiry.
        $holdMinutes = (int) config('richie_cinema.seat_hold_minutes', 10);
        $expiresAt = $nowUtc->addMinutes($holdMinutes);
        $seatCount = count($matchedSeats);
        $unitPrice = $showtime->price_per_seat;
        $totalAmount = $seatCount * $unitPrice;

        $booking = $this->createBookingWithUniqueCode(
            user: $user,
            showtime: $showtime,
            seatCount: $seatCount,
            unitPrice: $unitPrice,
            totalAmount: $totalAmount,
            expiresAt: $expiresAt,
        );

        // Step 5: insert booking_seats in ascending seat_id order; unique index (DBC-10) guarantees atomicity.
        foreach ($matchedSeats as $seat) {
            try {
                $bookingSeat = new BookingSeat;
                $bookingSeat->forceFill([
                    'booking_id' => $booking->id,
                    'showtime_id' => $showtime->id,
                    'studio_id' => $showtime->studio_id,
                    'seat_id' => $seat->id,
                    'is_active' => 1,
                    'expires_at' => $expiresAt,
                    'released_at' => null,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw SeatUnavailable::forLabels([$seatIdToLabel[$seat->id]], $showtime->ulid);
            }
        }

        return new HoldSeatsResult($booking, reusedExisting: false);
    }

    /**
     * @param  list<string>  $rawLabels
     * @return list<string>
     */
    private function normalizeAndValidateLabels(array $rawLabels): array
    {
        $maxSeats = (int) config('richie_cinema.max_seats_per_booking', 6);
        $labels = [];

        foreach ($rawLabels as $rawLabel) {
            $normalized = strtoupper(trim($rawLabel));

            if ($normalized === '' || ! SeatLabel::isValid($normalized)) {
                throw ValidationException::withMessages([
                    'seats' => __('validation.custom_rules.seat_label'),
                ]);
            }

            if (in_array($normalized, $labels, true)) {
                throw ValidationException::withMessages([
                    'seats' => __('validation.distinct', ['attribute' => 'kursi']),
                ]);
            }

            $labels[] = $normalized;
        }

        if ($labels === []) {
            throw ValidationException::withMessages([
                'seats' => __('validation.min.array', ['attribute' => 'kursi', 'min' => 1]),
            ]);
        }

        if (count($labels) > $maxSeats) {
            throw ValidationException::withMessages([
                'seats' => __('messages.seats.max_exceeded', ['max' => $maxSeats]),
            ]);
        }

        return $labels;
    }

    /**
     * @param  list<string>  $labels
     * @return array{0: list<Seat>, 1: array<int, string>}
     */
    private function resolveActiveSeats(int $studioId, array $labels): array
    {
        $rowLabels = [];

        foreach ($labels as $label) {
            if (preg_match('/^([A-Z]{1,3})([0-9]{1,3})\z/', $label, $matches) === 1) {
                $rowLabels[] = $matches[1];
            }
        }

        $seats = Seat::query()
            ->where('studio_id', $studioId)
            ->whereIn('row_label', array_values(array_unique($rowLabels)))
            ->get(['id', 'studio_id', 'row_label', 'number', 'is_enabled']);

        /** @var array<string, Seat> $seatsByLabel */
        $seatsByLabel = [];
        foreach ($seats as $seat) {
            $seatsByLabel[$seat->row_label.$seat->number] = $seat;
        }

        $invalidLabels = [];
        $matchedSeats = [];

        foreach ($labels as $label) {
            $seat = $seatsByLabel[$label] ?? null;

            if ($seat === null || ! $seat->is_enabled) {
                $invalidLabels[] = $label;

                continue;
            }

            $matchedSeats[] = $seat;
        }

        if ($invalidLabels !== []) {
            sort($invalidLabels, SORT_NATURAL);

            throw ValidationException::withMessages([
                'seats' => __('messages.seats.invalid_or_disabled', [
                    'seats' => implode(', ', $invalidLabels),
                ]),
            ]);
        }

        usort($matchedSeats, static fn (Seat $a, Seat $b): int => $a->id <=> $b->id);

        /** @var array<int, string> $seatIdToLabel */
        $seatIdToLabel = [];
        foreach ($matchedSeats as $seat) {
            $seatIdToLabel[$seat->id] = $seat->row_label.$seat->number;
        }

        return [$matchedSeats, $seatIdToLabel];
    }

    /**
     * @param  list<int>  $seatIds
     * @param  array<int, string>  $seatIdToLabel
     */
    private function releaseExpiredOrFailOnConflicts(
        Showtime $showtime,
        array $seatIds,
        array $seatIdToLabel,
        CarbonImmutable $nowUtc,
    ): void {
        $existingClaims = DB::table('booking_seats')
            ->join('bookings', 'bookings.id', '=', 'booking_seats.booking_id')
            ->where('booking_seats.showtime_id', $showtime->id)
            ->where('booking_seats.is_active', 1)
            ->whereIn('booking_seats.seat_id', $seatIds)
            ->select([
                'booking_seats.seat_id',
                'booking_seats.booking_id',
                'booking_seats.expires_at as claim_expires_at',
                'bookings.status as booking_status',
                'bookings.expires_at as booking_expires_at',
            ])
            ->get();

        /** @var array<int, list<int>> $expiredBookingSeatIds */
        $expiredBookingSeatIds = [];
        /** @var array<int, true> $conflictSeatIds */
        $conflictSeatIds = [];

        foreach ($existingClaims as $claim) {
            $seatId = (int) $claim->seat_id;
            $bookingId = (int) $claim->booking_id;
            $bookingStatus = is_string($claim->booking_status) ? $claim->booking_status : '';
            $claimExpiresRaw = is_string($claim->claim_expires_at) ? $claim->claim_expires_at : null;
            $bookingExpiresRaw = is_string($claim->booking_expires_at) ? $claim->booking_expires_at : null;

            $rawExpiry = $claimExpiresRaw ?? $bookingExpiresRaw;
            $expiresAt = $rawExpiry !== null ? CarbonImmutable::parse($rawExpiry, 'UTC')->utc() : null;

            if (
                $bookingStatus === BookingStatus::PendingPayment->value
                && $expiresAt !== null
                && $expiresAt->lte($nowUtc)
            ) {
                $expiredBookingSeatIds[$bookingId][] = $seatId;

                continue;
            }

            $conflictSeatIds[$seatId] = true;
        }

        ksort($expiredBookingSeatIds);

        foreach ($expiredBookingSeatIds as $expiredBookingId => $claimedSeatIds) {
            if ($this->expireBookings->expireBooking($expiredBookingId, $nowUtc)) {
                continue;
            }

            // Re-check with a current read so seats released concurrently by the scheduler are not marked unavailable.
            sort($claimedSeatIds);
            $stillActiveSeatIds = DB::table('booking_seats')
                ->where('showtime_id', $showtime->id)
                ->where('is_active', 1)
                ->whereIn('seat_id', $claimedSeatIds)
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->pluck('seat_id');

            foreach ($stillActiveSeatIds as $stillActiveSeatId) {
                $conflictSeatIds[(int) $stillActiveSeatId] = true;
            }
        }

        if ($conflictSeatIds !== []) {
            $conflictLabels = [];

            foreach (array_keys($conflictSeatIds) as $conflictSeatId) {
                if (isset($seatIdToLabel[$conflictSeatId])) {
                    $conflictLabels[] = $seatIdToLabel[$conflictSeatId];
                }
            }

            throw SeatUnavailable::forLabels($conflictLabels, $showtime->ulid);
        }
    }

    private function createBookingWithUniqueCode(
        User $user,
        Showtime $showtime,
        int $seatCount,
        int $unitPrice,
        int $totalAmount,
        CarbonImmutable $expiresAt,
    ): Booking {
        for ($attempt = 1; $attempt <= self::MAX_CODE_ATTEMPTS; $attempt++) {
            $booking = new Booking;
            $booking->forceFill([
                'ulid' => strtolower((string) Str::ulid()),
                'code' => ShortCode::bookingCode(),
                'user_id' => $user->id,
                'cinema_id' => $showtime->cinema_id,
                'showtime_id' => $showtime->id,
                'status' => BookingStatus::PendingPayment->value,
                'seat_count' => $seatCount,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'is_pending' => 1,
                'expires_at' => $expiresAt,
            ]);

            try {
                $booking->save();

                return $booking;
            } catch (UniqueConstraintViolationException $exception) {
                if ($this->isConstraintViolation($exception, 'bookings_code_unique') && $attempt < self::MAX_CODE_ATTEMPTS) {
                    continue;
                }

                throw $exception;
            }
        }

        throw new \RuntimeException('Unable to generate a unique booking code.');
    }

    private function findActivePendingBooking(int $userId, int $showtimeId, CarbonImmutable $nowUtc): ?Booking
    {
        return Booking::query()
            ->where('user_id', $userId)
            ->where('showtime_id', $showtimeId)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('is_pending', 1)
            ->where('expires_at', '>', $nowUtc)
            ->first();
    }

    private function isConstraintViolation(UniqueConstraintViolationException $exception, string $constraintName): bool
    {
        return str_contains($exception->getMessage(), $constraintName);
    }

    private function isDeadlockException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '40001' || $driverCode === 1213;
    }
}
