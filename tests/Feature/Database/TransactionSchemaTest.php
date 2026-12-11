<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @return array<string, object{COLUMN_NAME: string, COLUMN_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}>
 */
function transactionTableColumns(string $table): array
{
    /** @var list<object{COLUMN_NAME: string, COLUMN_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}> $columns */
    $columns = DB::select(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table],
    );

    $map = [];
    foreach ($columns as $column) {
        $map[$column->COLUMN_NAME] = $column;
    }

    return $map;
}

/**
 * @return list<list<string>>
 */
function transactionTableIndexColumns(string $table): array
{
    return array_map(
        static fn (array $index): array => $index['columns'],
        Schema::getIndexes($table),
    );
}

/**
 * @return array{userId: int, cinemaId: int, studioId: int, seatId: int, seatIdTwo: int, filmId: int, showtimeId: int}
 */
function seedTransactionFixtures(): array
{
    $now = now()->utc();
    $user = User::factory()->withRole(UserRole::Customer)->create();

    $cinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'tx-cinema-'.strtolower((string) Str::ulid()),
        'name' => 'Tx Cinema',
        'city' => 'Cikarang',
        'address' => 'Jl. Industri',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $studioId = DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'name' => 'Studio 1',
        'type' => 'regular',
        'grid_rows' => 2,
        'grid_cols' => 2,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $seatId = DB::table('seats')->insertGetId([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $seatIdTwo = DB::table('seats')->insertGetId([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 2,
        'grid_row' => 1,
        'grid_col' => 2,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $filmId = DB::table('films')->insertGetId([
        'slug' => 'tx-film-'.strtolower((string) Str::ulid()),
        'title' => 'Tx Film',
        'synopsis' => 'Sinopsis singkat.',
        'duration_minutes' => 120,
        'age_rating' => '13+',
        'release_date' => '2026-12-01',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $showtimeId = DB::table('showtimes')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'studio_id' => $studioId,
        'film_id' => $filmId,
        'starts_at' => $now->copy()->addDay(),
        'ends_at' => $now->copy()->addDay()->addMinutes(120),
        'price_per_seat' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return [
        'userId' => $user->id,
        'cinemaId' => $cinemaId,
        'studioId' => $studioId,
        'seatId' => $seatId,
        'seatIdTwo' => $seatIdTwo,
        'filmId' => $filmId,
        'showtimeId' => $showtimeId,
    ];
}

it('creates bookings table with composite fk, unique pending index, indexes, and check constraints', function (): void {
    $columns = transactionTableColumns('bookings');

    expect($columns)->toHaveKeys([
        'id', 'ulid', 'code', 'user_id', 'cinema_id', 'showtime_id',
        'status', 'seat_count', 'unit_price', 'total_amount', 'is_pending',
        'expires_at', 'paid_at', 'cancelled_at', 'expired_at',
        'created_at', 'updated_at',
    ])
        ->and($columns['ulid']->COLUMN_TYPE)->toBe('char(26)')
        ->and($columns['code']->COLUMN_TYPE)->toBe('char(8)')
        ->and($columns['status']->COLUMN_DEFAULT)->toBe('pending_payment')
        ->and($columns['is_pending']->IS_NULLABLE)->toBe('YES')
        ->and($columns['is_pending']->COLUMN_DEFAULT)->toBe('1');

    expect(transactionTableIndexColumns('bookings'))
        ->toContain(['ulid'])
        ->toContain(['code'])
        ->toContain(['id', 'showtime_id'])
        ->toContain(['user_id', 'showtime_id', 'is_pending'])
        ->toContain(['user_id', 'created_at'])
        ->toContain(['status', 'expires_at'])
        ->toContain(['cinema_id', 'status', 'paid_at'])
        ->toContain(['showtime_id', 'status'])
        ->toContain(['status', 'paid_at']);

    $fx = seedTransactionFixtures();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '23456789',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'pending_payment',
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
        'is_pending' => 1,
        'expires_at' => $now->copy()->addMinutes(10),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect($bookingId)->toBeGreaterThan(0);

    // Duplicate pending booking for same user + showtime must fail
    expect(fn (): int => DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '2345678A',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'pending_payment',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => 1,
        'expires_at' => $now->copy()->addMinutes(10),
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Mismatched total_amount check
    expect(fn (): int => DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '2345678B',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'cancelled',
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'cancelled_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Non-pending with is_pending = 1 must fail chk_bookings_pending
    expect(fn (): int => DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '2345678C',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'paid',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => 1,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Paid without paid_at must fail chk_bookings_stamps
    expect(fn (): int => DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '2345678D',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'paid',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Multiple historical cancelled/paid bookings allowed when is_pending IS NULL
    $paidId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '2345678E',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'paid',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect($paidId)->toBeGreaterThan($bookingId);
});

it('creates booking_seats table with composite fks, active seat uniqueness, and check constraints', function (): void {
    $columns = transactionTableColumns('booking_seats');

    expect($columns)->toHaveKeys([
        'id', 'booking_id', 'showtime_id', 'studio_id', 'seat_id',
        'is_active', 'expires_at', 'released_at', 'created_at', 'updated_at',
    ]);

    expect(transactionTableIndexColumns('booking_seats'))
        ->toContain(['showtime_id', 'seat_id', 'is_active'])
        ->toContain(['showtime_id', 'is_active'])
        ->toContain(['booking_id'])
        ->toContain(['is_active', 'expires_at']);

    $fx = seedTransactionFixtures();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '33456789',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'paid',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $bookingTwoId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '3345678A',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'cancelled',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'cancelled_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('booking_seats')->insert([
        'booking_id' => $bookingId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatId'],
        'is_active' => 1,
        'expires_at' => null,
        'released_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Active claim on same seat & showtime must fail
    expect(fn (): bool => DB::table('booking_seats')->insert([
        'booking_id' => $bookingTwoId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatId'],
        'is_active' => 1,
        'expires_at' => null,
        'released_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Released claim with is_active = NULL and released_at populated succeeds
    DB::table('booking_seats')->insert([
        'booking_id' => $bookingTwoId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatId'],
        'is_active' => null,
        'expires_at' => null,
        'released_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // is_active = 0 violates chk_bs_active
    expect(fn (): bool => DB::table('booking_seats')->insert([
        'booking_id' => $bookingTwoId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatIdTwo'],
        'is_active' => 0,
        'expires_at' => null,
        'released_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);
});

it('creates payment_attempts and payment_webhook_events tables with check and unique constraints', function (): void {
    $paColumns = transactionTableColumns('payment_attempts');
    $pweColumns = transactionTableColumns('payment_webhook_events');

    expect($paColumns)->toHaveKeys([
        'id', 'ulid', 'booking_id', 'idempotency_key', 'method', 'status',
        'amount', 'is_active', 'expires_at', 'completed_at', 'gateway_reference',
        'failure_reason', 'created_at', 'updated_at',
    ])
        ->and($pweColumns)->toHaveKeys([
            'id', 'event_id', 'payment_attempt_id', 'event_type', 'outcome',
            'payload', 'received_at', 'processed_at', 'created_at',
        ])
        ->and($pweColumns)->not->toHaveKey('updated_at');

    expect(transactionTableIndexColumns('payment_attempts'))
        ->toContain(['ulid'])
        ->toContain(['idempotency_key'])
        ->toContain(['booking_id', 'is_active'])
        ->toContain(['gateway_reference'])
        ->toContain(['booking_id', 'status']);

    expect(transactionTableIndexColumns('payment_webhook_events'))
        ->toContain(['event_id']);

    $fx = seedTransactionFixtures();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '43456789',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'pending_payment',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => 1,
        'expires_at' => $now->copy()->addMinutes(10),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $attemptId = DB::table('payment_attempts')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'idem-1',
        'method' => 'qris',
        'status' => 'initiated',
        'amount' => 45000,
        'is_active' => 1,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Second active attempt on same booking fails
    expect(fn (): int => DB::table('payment_attempts')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'idem-2',
        'method' => 'ewallet',
        'status' => 'initiated',
        'amount' => 45000,
        'is_active' => 1,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    // Invalid outcome on payment_webhook_events fails chk_pwe_outcome
    expect(fn (): int => DB::table('payment_webhook_events')->insertGetId([
        'event_id' => 'evt-bad',
        'payment_attempt_id' => $attemptId,
        'event_type' => 'payment.succeeded',
        'outcome' => 'invalid_outcome',
        'payload' => json_encode(['ok' => true]),
        'received_at' => $now,
        'processed_at' => $now,
        'created_at' => $now,
    ]))->toThrow(QueryException::class);

    DB::table('payment_webhook_events')->insert([
        'event_id' => 'evt-1',
        'payment_attempt_id' => $attemptId,
        'event_type' => 'payment.succeeded',
        'outcome' => 'processed',
        'payload' => json_encode(['status' => 'succeeded']),
        'received_at' => $now,
        'processed_at' => $now,
        'created_at' => $now,
    ]);

    // Duplicate event_id rejected
    expect(fn (): bool => DB::table('payment_webhook_events')->insert([
        'event_id' => 'evt-1',
        'payment_attempt_id' => $attemptId,
        'event_type' => 'payment.succeeded',
        'outcome' => 'processed',
        'payload' => json_encode(['status' => 'succeeded']),
        'received_at' => $now,
        'processed_at' => $now,
        'created_at' => $now,
    ]))->toThrow(QueryException::class);
});

it('creates tickets and ticket_validations tables with check and unique constraints', function (): void {
    $ticketColumns = transactionTableColumns('tickets');
    $validationColumns = transactionTableColumns('ticket_validations');

    expect($ticketColumns)->toHaveKeys([
        'id', 'ulid', 'code', 'booking_seat_id', 'token_hash', 'status', 'used_at', 'created_at', 'updated_at',
    ])
        ->and($validationColumns)->toHaveKeys([
            'id', 'ticket_id', 'validator_user_id', 'cinema_id', 'outcome', 'attempted_at', 'request_id', 'created_at',
        ])
        ->and($validationColumns)->not->toHaveKey('updated_at');

    expect(transactionTableIndexColumns('tickets'))
        ->toContain(['ulid'])
        ->toContain(['code'])
        ->toContain(['booking_seat_id'])
        ->toContain(['token_hash']);

    expect(transactionTableIndexColumns('ticket_validations'))
        ->toContain(['cinema_id', 'attempted_at'])
        ->toContain(['ticket_id']);

    $fx = seedTransactionFixtures();
    $validator = User::factory()->withRole(UserRole::Validator)->create();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '53456789',
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => 'paid',
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $bookingSeatId = DB::table('booking_seats')->insertGetId([
        'booking_id' => $bookingId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatId'],
        'is_active' => 1,
        'expires_at' => null,
        'released_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Status 'used' without used_at fails chk_tickets_used
    expect(fn (): int => DB::table('tickets')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '23456789AB',
        'booking_seat_id' => $bookingSeatId,
        'token_hash' => hash('sha256', 'tok-bad'),
        'status' => 'used',
        'used_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    $ticketId = DB::table('tickets')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => '23456789AC',
        'booking_seat_id' => $bookingSeatId,
        'token_hash' => hash('sha256', 'tok-good'),
        'status' => 'used',
        'used_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('ticket_validations')->insert([
        'ticket_id' => $ticketId,
        'validator_user_id' => $validator->id,
        'cinema_id' => $fx['cinemaId'],
        'outcome' => 'accepted',
        'attempted_at' => $now,
        'request_id' => 'req-1',
        'created_at' => $now,
    ]);

    expect(fn (): bool => DB::table('ticket_validations')->insert([
        'ticket_id' => null,
        'validator_user_id' => $validator->id,
        'cinema_id' => $fx['cinemaId'],
        'outcome' => 'bogus_outcome',
        'attempted_at' => $now,
        'created_at' => $now,
    ]))->toThrow(QueryException::class);
});
