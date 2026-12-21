<?php

declare(strict_types=1);

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Exceptions\SimulationDisabled;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use App\Payments\ChargeRequest;
use App\Payments\ChargeResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * @return array<string, array{0: callable(): PaymentGateway, 1: string|null}>
 */
dataset('payment_gateways', [
    'simulated' => [
        static fn (): PaymentGateway => app(SimulatedPaymentGateway::class),
        'SIM-',
    ],
]);

it('binds PaymentGateway to an implementation passing the gateway contract', function (callable $factory, ?string $expectedPrefix): void {
    config(['richie_cinema.payment.simulation' => true]);

    /** @var PaymentGateway $gateway */
    $gateway = $factory();
    $attemptUlid = strtolower((string) Str::ulid());
    $expiresAt = CarbonImmutable::parse('2026-12-20 06:08:00', 'UTC');

    $request = new ChargeRequest(
        attemptUlid: $attemptUlid,
        bookingUlid: strtolower((string) Str::ulid()),
        bookingCode: 'ABCD2345',
        method: PaymentMethod::Qris,
        amount: 90000,
        expiresAt: $expiresAt,
    );

    $result = $gateway->createCharge($request);

    expect($result)->toBeInstanceOf(ChargeResult::class)
        ->and($result->reference)->not->toBe('')
        ->and(strlen($result->reference))->toBeLessThanOrEqual(64)
        ->and($result->redirectUrl)->not->toBe('')
        ->toContain($attemptUlid)
        ->and($result->expiresAt->equalTo($expiresAt))->toBeTrue();

    if ($expectedPrefix !== null) {
        expect($result->reference)->toBe($expectedPrefix.strtoupper($attemptUlid));
    }

    expect($gateway->redirectUrlFor($attemptUlid, $result->reference))
        ->toBe($result->redirectUrl);
})->with('payment_gateways')->group('T-PY-28');

it('fails closed when payment simulation is disabled on the simulated gateway', function (): void {
    config(['richie_cinema.payment.simulation' => false]);

    $gateway = app(SimulatedPaymentGateway::class);
    $attemptUlid = strtolower((string) Str::ulid());
    $request = new ChargeRequest(
        attemptUlid: $attemptUlid,
        bookingUlid: strtolower((string) Str::ulid()),
        bookingCode: 'ABCD2345',
        method: PaymentMethod::Ewallet,
        amount: 45000,
        expiresAt: CarbonImmutable::parse('2026-12-20 06:08:00', 'UTC'),
    );

    expect(fn (): ChargeResult => $gateway->createCharge($request))
        ->toThrow(SimulationDisabled::class);

    expect(fn (): string => $gateway->redirectUrlFor($attemptUlid, 'SIM-'.strtoupper($attemptUlid)))
        ->toThrow(SimulationDisabled::class);
})->group('T-PY-28', 'T-PY-25');

it('resolves PaymentGateway from the service container', function (): void {
    expect(app(PaymentGateway::class))->toBeInstanceOf(SimulatedPaymentGateway::class);
})->group('T-PY-28');
