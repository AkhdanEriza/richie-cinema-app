<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Authorization\CinemaScope;
use App\Authorization\MissingCinemaAssignment;
use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Enums\UserRole;
use App\Logging\OperationalLogger;
use App\Models\Booking;
use App\Models\Ticket;
use App\Models\TicketValidation;
use App\Models\User;
use App\Rules\TicketCode;
use App\Rules\TicketScan;
use App\Support\InputNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ValidateTicket
{
    public function __construct(
        private readonly OperationalLogger $operationalLogger,
    ) {}

    public function handle(User $validator, string $rawValue, ?string $requestId = null): ValidateTicketResult
    {
        $scope = CinemaScope::for($validator);
        $validatorCinemaId = $scope->cinemaId();

        if ($validator->role !== UserRole::Validator) {
            throw new AuthorizationException('Hanya petugas validasi yang dapat memvalidasi tiket.');
        }

        if ($validatorCinemaId === null) {
            throw new MissingCinemaAssignment;
        }

        $now = CarbonImmutable::now('UTC');
        $resolvedRequestId = $this->resolveRequestId($requestId);
        $normalized = InputNormalizer::ticketInput($rawValue);

        if ($normalized !== null && TicketScan::isValid($normalized)) {
            $mode = 'token';
            $token = substr($normalized, 4);
            $ticket = $this->findTicketByTokenHash(hash('sha256', $token));
        } elseif ($normalized !== null && TicketCode::isValid($normalized)) {
            $mode = 'code';
            $ticket = $this->findTicketByCode($normalized);
        } else {
            $mode = $normalized !== null && str_starts_with($normalized, 'RC1.') ? 'token' : 'invalid';

            $this->recordValidation(
                ticketId: null,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedInvalidToken,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedInvalidToken,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        if ($ticket === null) {
            $this->recordValidation(
                ticketId: null,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedNotFound,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedNotFound,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        $bookingSeat = $ticket->bookingSeat;
        $booking = $bookingSeat?->booking;

        if ($booking === null) {
            $this->recordValidation(
                ticketId: null,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedNotFound,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedNotFound,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        if (! $scope->allowsCinema($booking->cinema_id)) {
            $this->recordValidation(
                ticketId: null,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedNotFound,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            // Never log raw input, token, or ticket code.
            $this->operationalLogger->record(OperationalEvent::SecurityTicketWrongCinema, [
                'user_ulid' => $validator->ulid,
                'role' => $validator->role->value,
                'validator_cinema_id' => $validatorCinemaId,
                'ticket_cinema_id' => $booking->cinema_id,
                'ticket_ulid' => $ticket->ulid,
                'mode' => $mode,
            ]);

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedNotFound,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        Gate::forUser($validator)->authorize('validate', $ticket);

        if ($booking->status !== BookingStatus::Paid) {
            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedNotValid,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedNotValid,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        if ($ticket->status === TicketStatus::Used) {
            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedAlreadyUsed,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedAlreadyUsed,
                mode: $mode,
                attemptedAt: $now,
                usedAt: $ticket->used_at?->utc(),
            );
        }

        $showtime = $booking->showtime;
        $seat = $bookingSeat->seat;
        $film = $showtime?->film;
        $studio = $showtime?->studio;

        if ($showtime === null || $seat === null || $film === null || $studio === null) {
            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedNotValid,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedNotValid,
                mode: $mode,
                attemptedAt: $now,
            );
        }

        $windowMinutes = (int) config('richie_cinema.ticket_validation_window_before_minutes', 60);
        $startsAt = $showtime->starts_at->utc();
        $endsAt = $showtime->ends_at->utc();
        $windowStart = $startsAt->subMinutes($windowMinutes);

        if ($now->lessThan($windowStart) || $now->greaterThan($endsAt)) {
            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedOutsideWindow,
                attemptedAt: $now,
                requestId: $resolvedRequestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedOutsideWindow,
                mode: $mode,
                attemptedAt: $now,
                showtimeStartsAt: $startsAt,
                showtimeEndsAt: $endsAt,
            );
        }

        try {
            return DB::transaction(
                fn (): ValidateTicketResult => $this->redeemWithinTransaction(
                    ticket: $ticket,
                    validator: $validator,
                    validatorCinemaId: $validatorCinemaId,
                    mode: $mode,
                    now: $now,
                    requestId: $resolvedRequestId,
                    filmTitle: $film->title,
                    studioName: $studio->name,
                    studioType: $studio->type->value,
                    startsAt: $startsAt,
                    endsAt: $endsAt,
                    seatLabel: $seat->row_label.$seat->number,
                ),
                3,
            );
        } catch (QueryException $exception) {
            if ($this->isDeadlockException($exception)) {
                $this->operationalLogger->record(OperationalEvent::DatabaseDeadlockRetriesExceeded, [
                    'action' => self::class,
                    'ticket_ulid' => $ticket->ulid,
                    'user_ulid' => $validator->ulid,
                ]);
            }

            throw $exception;
        }
    }

    private function redeemWithinTransaction(
        Ticket $ticket,
        User $validator,
        int $validatorCinemaId,
        string $mode,
        CarbonImmutable $now,
        ?string $requestId,
        string $filmTitle,
        string $studioName,
        string $studioType,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        string $seatLabel,
    ): ValidateTicketResult {
        $affected = DB::table('tickets')
            ->where('id', $ticket->id)
            ->where('status', TicketStatus::Valid->value)
            ->update([
                'status' => TicketStatus::Used->value,
                'used_at' => $now,
                'updated_at' => $now,
            ]);

        if ($affected === 1) {
            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::Accepted,
                attemptedAt: $now,
                requestId: $requestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::Accepted,
                mode: $mode,
                attemptedAt: $now,
                filmTitle: $filmTitle,
                studioName: $studioName,
                studioType: $studioType,
                showtimeStartsAt: $startsAt,
                showtimeEndsAt: $endsAt,
                seatLabel: $seatLabel,
                usedAt: $now,
            );
        }

        $latestRow = DB::table('tickets')
            ->where('id', $ticket->id)
            ->sharedLock()
            ->select(['status', 'used_at'])
            ->first();

        $latestStatus = is_object($latestRow) && is_string($latestRow->status ?? null)
            ? $latestRow->status
            : null;

        if ($latestStatus === TicketStatus::Used->value) {
            $latestUsedAtRaw = $latestRow->used_at ?? null;
            $latestUsedAt = is_string($latestUsedAtRaw) && $latestUsedAtRaw !== ''
                ? CarbonImmutable::parse($latestUsedAtRaw, 'UTC')
                : null;

            $this->recordValidation(
                ticketId: $ticket->id,
                validatorId: $validator->id,
                cinemaId: $validatorCinemaId,
                outcome: TicketValidationOutcome::RejectedAlreadyUsed,
                attemptedAt: $now,
                requestId: $requestId,
            );

            return new ValidateTicketResult(
                outcome: TicketValidationOutcome::RejectedAlreadyUsed,
                mode: $mode,
                attemptedAt: $now,
                usedAt: $latestUsedAt,
            );
        }

        $this->recordValidation(
            ticketId: $ticket->id,
            validatorId: $validator->id,
            cinemaId: $validatorCinemaId,
            outcome: TicketValidationOutcome::RejectedNotValid,
            attemptedAt: $now,
            requestId: $requestId,
        );

        return new ValidateTicketResult(
            outcome: TicketValidationOutcome::RejectedNotValid,
            mode: $mode,
            attemptedAt: $now,
        );
    }

    private function findTicketByTokenHash(string $tokenHash): ?Ticket
    {
        return $this->ticketValidationQuery()
            ->where('token_hash', $tokenHash)
            ->first();
    }

    private function findTicketByCode(string $code): ?Ticket
    {
        return $this->ticketValidationQuery()
            ->where('code', $code)
            ->first();
    }

    /**
     * Load only ticket, seat, showtime, film, and studio data — never the booking owner.
     *
     * @return Builder<Ticket>
     */
    private function ticketValidationQuery(): Builder
    {
        return Ticket::query()->with([
            'bookingSeat.seat',
            'bookingSeat.booking' => static fn (BelongsTo $query) => $query->select(['id', 'cinema_id', 'showtime_id', 'status']),
            'bookingSeat.booking.showtime' => static fn (BelongsTo $query) => $query->withTrashed(),
            'bookingSeat.booking.showtime.film' => static fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'title']),
            'bookingSeat.booking.showtime.studio' => static fn (BelongsTo $query) => $query->select(['id', 'name', 'type']),
        ]);
    }

    private function recordValidation(
        ?int $ticketId,
        int $validatorId,
        int $cinemaId,
        TicketValidationOutcome $outcome,
        CarbonImmutable $attemptedAt,
        ?string $requestId,
    ): void {
        TicketValidation::query()->create([
            'ticket_id' => $ticketId,
            'validator_user_id' => $validatorId,
            'cinema_id' => $cinemaId,
            'outcome' => $outcome,
            'attempted_at' => $attemptedAt,
            'request_id' => $requestId,
        ]);
    }

    private function resolveRequestId(?string $requestId): ?string
    {
        if (is_string($requestId) && $requestId !== '') {
            return Str::substr($requestId, 0, 64);
        }

        $contextRequestId = Context::get('request_id');

        if (is_string($contextRequestId) && $contextRequestId !== '') {
            return Str::substr($contextRequestId, 0, 64);
        }

        return null;
    }

    private function isDeadlockException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '40001' || $driverCode === 1213;
    }
}
