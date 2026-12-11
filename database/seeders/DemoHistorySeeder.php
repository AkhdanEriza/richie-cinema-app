<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Admin\GenerateShowtimes;
use App\Enums\PaymentMethod;
use App\Enums\TicketValidationOutcome;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\TicketValidation;
use App\Models\User;
use App\Pricing\PriceCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoHistorySeeder extends Seeder
{
    public function run(PriceCalculator $priceCalculator): void
    {
        if (! app()->environment(['local', 'testing']) && config('richie_cinema.demo.mode') !== true) {
            return;
        }

        $todayWib = now('Asia/Jakarta')->startOfDay();
        $rangeStartUtc = $todayWib->subDays(30)->utc();
        $rangeEndUtc = $todayWib->utc();

        $cinemas = Cinema::query()
            ->where('is_enabled', true)
            ->with(['studios' => static function ($query): void {
                $query->orderBy('id')->with(['seats' => static function ($seatQuery): void {
                    $seatQuery->where('is_enabled', true)->orderBy('grid_row')->orderBy('grid_col');
                }]);
            }])
            ->orderBy('id')
            ->get();

        $films = Film::query()
            ->where('duration_minutes', '<=', 150)
            ->orderBy('id')
            ->get()
            ->values();

        if ($cinemas->isEmpty() || $films->isEmpty()) {
            return;
        }

        $customers = User::query()
            ->where('role', UserRole::Customer->value)
            ->whereNotNull('email_verified_at')
            ->whereNull('locked_at')
            ->orderBy('id')
            ->get()
            ->values();

        if ($customers->isEmpty()) {
            $customers = collect([User::factory()->customer()->create()]);
        }

        /** @var array<int, int> $validatorIdsByCinema */
        $validatorIdsByCinema = [];
        if (app()->environment(['local', 'testing'])) {
            CinemaStaff::query()
                ->whereHas('user', static function ($query): void {
                    $query->where('role', UserRole::Validator->value)->whereNull('locked_at');
                })
                ->orderBy('id')
                ->get()
                ->each(function (CinemaStaff $assignment) use (&$validatorIdsByCinema): void {
                    $validatorIdsByCinema[$assignment->cinema_id] ??= $assignment->user_id;
                });
        }

        /** @var array<int, array<string, Showtime>> $existingShowtimes */
        $existingShowtimes = [];
        Showtime::withTrashed()
            ->where('starts_at', '>=', $rangeStartUtc)
            ->where('starts_at', '<', $rangeEndUtc)
            ->get()
            ->each(function (Showtime $showtime) use (&$existingShowtimes): void {
                $existingShowtimes[$showtime->studio_id][$showtime->starts_at->utc()->format('Y-m-d H:i:s')] = $showtime;
            });

        /** @var array<string, bool> $existingKeys */
        $existingKeys = [];
        PaymentAttempt::query()
            ->where('idempotency_key', 'like', 'demo-hist-%')
            ->pluck('idempotency_key')
            ->each(function (string $key) use (&$existingKeys): void {
                $existingKeys[$key] = true;
            });

        /** @var array<int, array<int, bool>> $claimedSeatsByShowtime */
        $claimedSeatsByShowtime = [];
        BookingSeat::query()
            ->where('is_active', 1)
            ->whereIn(
                'showtime_id',
                Showtime::withTrashed()
                    ->where('starts_at', '>=', $rangeStartUtc)
                    ->where('starts_at', '<', $rangeEndUtc)
                    ->select('id'),
            )
            ->get(['showtime_id', 'seat_id'])
            ->each(function (BookingSeat $claim) use (&$claimedSeatsByShowtime): void {
                $claimedSeatsByShowtime[$claim->showtime_id][$claim->seat_id] = true;
            });

        $filmCount = $films->count();
        $customerCount = $customers->count();
        $paymentMethods = PaymentMethod::cases();
        $globalStudioIndex = 0;
        /** @var array<int, int> $studioOffsets */
        $studioOffsets = [];

        foreach ($cinemas as $cinema) {
            foreach ($cinema->studios as $studio) {
                $studioOffsets[$studio->id] = $globalStudioIndex++;
            }
        }

        for ($dayOffset = 30; $dayOffset >= 1; $dayOffset--) {
            $dayWib = $todayWib->subDays($dayOffset);
            $isWeekend = $dayWib->isWeekend();
            $slots = $isWeekend ? GenerateShowtimes::WEEKEND_SLOTS_WIB : GenerateShowtimes::WEEKDAY_SLOTS_WIB;

            DB::transaction(function () use (
                $dayOffset,
                $dayWib,
                $isWeekend,
                $slots,
                $cinemas,
                $films,
                $filmCount,
                $customers,
                $customerCount,
                $validatorIdsByCinema,
                $priceCalculator,
                $paymentMethods,
                $studioOffsets,
                &$existingShowtimes,
                &$existingKeys,
                &$claimedSeatsByShowtime,
            ): void {
                foreach ($cinemas as $cinemaIndex => $cinema) {
                    $studios = $cinema->studios->values();
                    if ($studios->isEmpty()) {
                        continue;
                    }

                    /** @var list<Showtime> $dayShowtimes */
                    $dayShowtimes = [];

                    foreach ($studios as $studio) {
                        $studioIndex = $studioOffsets[$studio->id] ?? 0;

                        foreach ($slots as $slotIndex => $slot) {
                            $startsAtUtc = $dayWib->setTimeFromTimeString($slot)->utc();
                            $slotKey = $startsAtUtc->format('Y-m-d H:i:s');

                            if (isset($existingShowtimes[$studio->id][$slotKey])) {
                                $dayShowtimes[] = $existingShowtimes[$studio->id][$slotKey];

                                continue;
                            }

                            $filmIndex = ($studioIndex * 3 + $dayOffset * 2 + $slotIndex) % $filmCount;
                            /** @var Film $film */
                            $film = $films->get($filmIndex);

                            $showtime = Showtime::factory()
                                ->for($studio)
                                ->for($film)
                                ->past($startsAtUtc)
                                ->create([
                                    'cinema_id' => $cinema->id,
                                    'ends_at' => $startsAtUtc->addMinutes($film->duration_minutes),
                                    'price_per_seat' => $priceCalculator->calculate($studio, $startsAtUtc),
                                ]);

                            $existingShowtimes[$studio->id][$slotKey] = $showtime;
                            $dayShowtimes[] = $showtime;
                        }
                    }

                    if ($dayShowtimes === []) {
                        continue;
                    }

                    $bookingCount = $isWeekend
                        ? 12 + (($dayOffset + $cinemaIndex) % 4)
                        : 8 + (($dayOffset + $cinemaIndex) % 4);

                    $validatorId = $validatorIdsByCinema[$cinema->id] ?? null;

                    for ($orderIndex = 0; $orderIndex < $bookingCount; $orderIndex++) {
                        $idempotencyKey = sprintf('demo-hist-%s-%d-%d', $dayWib->format('Ymd'), $cinema->id, $orderIndex);

                        if (isset($existingKeys[$idempotencyKey])) {
                            continue;
                        }

                        $showtime = $dayShowtimes[($orderIndex * 3 + $dayOffset) % count($dayShowtimes)];
                        /** @var Studio|null $studio */
                        $studio = $studios->firstWhere('id', $showtime->studio_id);

                        if ($studio === null) {
                            continue;
                        }

                        $seatTotal = 1 + (($dayOffset + $cinemaIndex + $orderIndex) % 4);
                        $availableLabels = $this->pickFreeSeatLabels($studio, $showtime->id, $seatTotal, $claimedSeatsByShowtime);

                        if ($availableLabels === []) {
                            continue;
                        }

                        /** @var User $customer */
                        $customer = $customers->get(($dayOffset + $orderIndex) % $customerCount);
                        $paidAt = $showtime->starts_at->subHours(2 + ($orderIndex % 4));
                        $holdExpiresAt = $paidAt->addMinutes((int) config('richie_cinema.seat_hold_minutes', 10));

                        $booking = Booking::factory()
                            ->for($customer)
                            ->for($showtime)
                            ->paid($paidAt)
                            ->withSeats($availableLabels)
                            ->create([
                                'cinema_id' => $cinema->id,
                                'unit_price' => $showtime->price_per_seat,
                                'expires_at' => $holdExpiresAt,
                            ]);

                        $attemptMethod = $paymentMethods[($dayOffset + $orderIndex) % count($paymentMethods)];
                        PaymentAttempt::factory()
                            ->for($booking)
                            ->succeeded($paidAt)
                            ->create([
                                'idempotency_key' => $idempotencyKey,
                                'method' => $attemptMethod->value,
                                'amount' => $booking->total_amount,
                                'expires_at' => $holdExpiresAt,
                            ]);

                        $existingKeys[$idempotencyKey] = true;

                        $booking->load('bookingSeats');
                        $validatedAt = $showtime->starts_at->subMinutes(15);

                        foreach ($booking->bookingSeats as $bookingSeat) {
                            if ($validatorId !== null) {
                                $ticket = Ticket::factory()
                                    ->for($bookingSeat)
                                    ->used($validatedAt)
                                    ->create();

                                TicketValidation::query()->create([
                                    'ticket_id' => $ticket->id,
                                    'validator_user_id' => $validatorId,
                                    'cinema_id' => $cinema->id,
                                    'outcome' => TicketValidationOutcome::Accepted,
                                    'attempted_at' => $validatedAt,
                                    'request_id' => 'demo-hist-'.$ticket->ulid,
                                ]);
                            } else {
                                Ticket::factory()
                                    ->for($bookingSeat)
                                    ->valid()
                                    ->create();
                            }
                        }
                    }
                }
            });
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $claimedSeatsByShowtime
     * @return list<string>
     */
    private function pickFreeSeatLabels(
        Studio $studio,
        int $showtimeId,
        int $desiredCount,
        array &$claimedSeatsByShowtime,
    ): array {
        $labels = [];

        foreach ($studio->seats as $seat) {
            /** @var Seat $seat */
            if (isset($claimedSeatsByShowtime[$showtimeId][$seat->id])) {
                continue;
            }

            $claimedSeatsByShowtime[$showtimeId][$seat->id] = true;
            $labels[] = $seat->row_label.$seat->number;

            if (count($labels) === $desiredCount) {
                return $labels;
            }
        }

        return $labels;
    }
}
