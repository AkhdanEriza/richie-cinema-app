<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\ShortCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

/**
 * @return array{userId: int, validatorId: int, cinemaId: int, studioId: int, seatId: int, showtimeId: int}
 */
function seedIntegrityBase(): array
{
    $now = now()->utc();
    $user = User::factory()->withRole(UserRole::Customer)->create();
    $validator = User::factory()->withRole(UserRole::Validator)->create();

    $cinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'ic-cinema-'.strtolower((string) Str::ulid()),
        'name' => 'IC Cinema',
        'city' => 'Cikarang',
        'address' => 'Jl. IC',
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

    $filmId = DB::table('films')->insertGetId([
        'slug' => 'ic-film-'.strtolower((string) Str::ulid()),
        'title' => 'IC Film',
        'synopsis' => 'Sinopsis.',
        'duration_minutes' => 100,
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
        'ends_at' => $now->copy()->addDay()->addMinutes(100),
        'price_per_seat' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return [
        'userId' => $user->id,
        'validatorId' => $validator->id,
        'cinemaId' => $cinemaId,
        'studioId' => $studioId,
        'seatId' => $seatId,
        'showtimeId' => $showtimeId,
    ];
}

it('generates short codes without ambiguous characters and deterministic ticket tokens', function (): void {
    config()->set('richie_cinema.ticket.token_key', str_repeat('a', 64));

    for ($i = 0; $i < 25; $i++) {
        $bookingCode = ShortCode::bookingCode();
        $ticketCode = ShortCode::ticketCode();

        expect($bookingCode)->toMatch('/^[2-9A-HJKMNP-Z]{8}$/')
            ->and($ticketCode)->toMatch('/^[2-9A-HJKMNP-Z]{10}$/');
    }

    $ulid = strtolower((string) Str::ulid());
    $token = ShortCode::ticketToken($ulid);
    $hash = ShortCode::ticketTokenHash($ulid);

    expect($token)->toMatch('/^[A-Z2-7]{32}$/')
        ->and($hash)->toBe(hash('sha256', $token))
        ->and(ShortCode::ticketToken($ulid))->toBe($token);
});

it('passes integrity check when database has consistent transactions', function (): void {
    $fx = seedIntegrityBase();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::Paid->value,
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

    DB::table('payment_attempts')->insert([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'ic-ok-1',
        'method' => PaymentMethod::Qris->value,
        'status' => PaymentStatus::Succeeded->value,
        'amount' => 45000,
        'is_active' => null,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $ticketUlid = strtolower((string) Str::ulid());
    $ticketId = DB::table('tickets')->insertGetId([
        'ulid' => $ticketUlid,
        'code' => ShortCode::ticketCode(),
        'booking_seat_id' => $bookingSeatId,
        'token_hash' => ShortCode::ticketTokenHash($ticketUlid),
        'status' => TicketStatus::Used->value,
        'used_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('ticket_validations')->insert([
        'ticket_id' => $ticketId,
        'validator_user_id' => $fx['validatorId'],
        'cinema_id' => $fx['cinemaId'],
        'outcome' => TicketValidationOutcome::Accepted->value,
        'attempted_at' => $now,
        'created_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-01: 0 temuan')
        ->expectsOutputToContain('IC-05: 0 temuan')
        ->assertSuccessful();
})->group('IC-01', 'IC-02', 'IC-03', 'IC-04', 'IC-05');

it('detects IC-01 paid booking missing tickets and logs critical security alert', function (): void {
    $securityLogger = Mockery::mock(LoggerInterface::class);
    $securityLogger->shouldReceive('log')
        ->once()
        ->with('critical', 'integrity.check_failed', Mockery::on(static fn (array $context): bool => ($context['findings']['IC-01'] ?? 0) === 1));
    Log::shouldReceive('channel')->with('security')->andReturn($securityLogger);

    $fx = seedIntegrityBase();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::Paid->value,
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->addMinutes(10),
        'paid_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('payment_attempts')->insert([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'ic-01-1',
        'method' => PaymentMethod::Qris->value,
        'status' => PaymentStatus::Succeeded->value,
        'amount' => 45000,
        'is_active' => null,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-01: 1 temuan')
        ->assertFailed();
})->group('IC-01');

it('detects IC-02 active seat claim on expired or cancelled booking', function (): void {
    $fx = seedIntegrityBase();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::Expired->value,
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => null,
        'expires_at' => $now->copy()->subMinutes(1),
        'expired_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('booking_seats')->insert([
        'booking_id' => $bookingId,
        'showtime_id' => $fx['showtimeId'],
        'studio_id' => $fx['studioId'],
        'seat_id' => $fx['seatId'],
        'is_active' => 1,
        'expires_at' => $now->copy()->subMinutes(1),
        'released_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-02: 1 temuan')
        ->assertFailed();
})->group('IC-02');

it('detects IC-03 pending booking without matching active seat claims', function (): void {
    $fx = seedIntegrityBase();
    $now = now()->utc();

    DB::table('bookings')->insert([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::PendingPayment->value,
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'is_pending' => 1,
        'expires_at' => $now->copy()->addMinutes(10),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-03: 1 temuan')
        ->assertFailed();
})->group('IC-03');

it('detects IC-04 paid booking with missing or mismatched payment attempt', function (): void {
    $fx = seedIntegrityBase();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::Paid->value,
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

    $ticketUlid = strtolower((string) Str::ulid());
    DB::table('tickets')->insert([
        'ulid' => $ticketUlid,
        'code' => ShortCode::ticketCode(),
        'booking_seat_id' => $bookingSeatId,
        'token_hash' => ShortCode::ticketTokenHash($ticketUlid),
        'status' => TicketStatus::Valid->value,
        'used_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('payment_attempts')->insert([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'ic-04-mismatch',
        'method' => PaymentMethod::Qris->value,
        'status' => PaymentStatus::Succeeded->value,
        'amount' => 40000,
        'is_active' => null,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-04: 1 temuan')
        ->assertFailed();
})->group('IC-04');

it('detects IC-05 used ticket without accepted validation record', function (): void {
    $fx = seedIntegrityBase();
    $now = now()->utc();

    $bookingId = DB::table('bookings')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'code' => ShortCode::bookingCode(),
        'user_id' => $fx['userId'],
        'cinema_id' => $fx['cinemaId'],
        'showtime_id' => $fx['showtimeId'],
        'status' => BookingStatus::Paid->value,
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

    DB::table('payment_attempts')->insert([
        'ulid' => strtolower((string) Str::ulid()),
        'booking_id' => $bookingId,
        'idempotency_key' => 'ic-05-ok',
        'method' => PaymentMethod::Qris->value,
        'status' => PaymentStatus::Succeeded->value,
        'amount' => 45000,
        'is_active' => null,
        'expires_at' => $now->copy()->addMinutes(8),
        'completed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $ticketUlid = strtolower((string) Str::ulid());
    DB::table('tickets')->insert([
        'ulid' => $ticketUlid,
        'code' => ShortCode::ticketCode(),
        'booking_seat_id' => $bookingSeatId,
        'token_hash' => ShortCode::ticketTokenHash($ticketUlid),
        'status' => TicketStatus::Used->value,
        'used_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-05: 1 temuan')
        ->assertFailed();
})->group('IC-05');
