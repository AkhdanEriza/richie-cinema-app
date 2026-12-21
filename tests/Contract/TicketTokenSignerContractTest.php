<?php

declare(strict_types=1);

use App\Contracts\TicketTokenSigner;
use App\Infrastructure\Tickets\HmacTicketTokenSigner;
use Illuminate\Support\Str;

/**
 * @return array<string, array{0: callable(): TicketTokenSigner}>
 */
dataset('ticket_token_signers', [
    'hmac' => [
        static fn (): TicketTokenSigner => app(HmacTicketTokenSigner::class),
    ],
]);

beforeEach(function (): void {
    config(['richie_cinema.ticket.token_key' => str_repeat('a1', 32)]);
});

it('derives deterministic 32-char base32 tokens and matching SHA-256 hashes', function (callable $factory): void {
    /** @var TicketTokenSigner $signer */
    $signer = $factory();
    $ulidA = strtolower((string) Str::ulid());
    $ulidB = strtolower((string) Str::ulid());

    $tokenA1 = $signer->sign($ulidA);
    $tokenA2 = $signer->sign($ulidA);
    $tokenB = $signer->sign($ulidB);

    expect($tokenA1)
        ->toMatch('/^[A-Z2-7]{32}$/')
        ->toBe($tokenA2)
        ->not->toBe($tokenB);

    expect($signer->hash($ulidA))
        ->toMatch('/^[a-f0-9]{64}$/')
        ->toBe(hash('sha256', $tokenA1));
})->with('ticket_token_signers')->group('T-TK-03');

it('resolves TicketTokenSigner from the service container', function (): void {
    expect(app(TicketTokenSigner::class))->toBeInstanceOf(HmacTicketTokenSigner::class);
})->group('T-TK-03');
