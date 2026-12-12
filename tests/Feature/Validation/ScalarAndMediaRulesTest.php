<?php

declare(strict_types=1);

use App\Rules\IdempotencyKey;
use App\Rules\Money;
use App\Rules\PersonName;
use App\Rules\PosterChoice;
use App\Rules\SeatLabel;
use App\Rules\Slug;
use App\Rules\TicketCode;
use App\Rules\TicketScan;
use App\Rules\TicketValidationInput;
use App\Rules\TrailerUrl;
use Illuminate\Support\Facades\Validator;

it('validates boundary values for scalar, ticket, money, and media rules', function (string $field, mixed $value, array $rules, bool $expectedPasses): void {
    $validator = Validator::make([$field => $value], [$field => $rules]);

    expect($validator->passes())->toBe($expectedPasses);
})->with([
    'slug min 1 char passes' => ['slug', 'a', [new Slug], true],
    'slug max 160 chars passes' => ['slug', str_repeat('a', 160), [new Slug], true],
    'slug empty fails' => ['slug', '', ['required', new Slug], false],
    'slug 161 chars fails' => ['slug', str_repeat('a', 161), [new Slug], false],
    'slug uppercase fails' => ['slug', 'Film-Baru', [new Slug], false],
    'slug trailing hyphen fails' => ['slug', 'film-', [new Slug], false],
    'seat label min A1 passes' => ['seat', 'A1', [new SeatLabel], true],
    'seat label max ZZZ999 passes' => ['seat', 'ZZZ999', [new SeatLabel], true],
    'seat label 4 letters fails' => ['seat', 'AAAA1', [new SeatLabel], false],
    'seat label 4 digits fails' => ['seat', 'A1000', [new SeatLabel], false],
    'seat label lowercase fails' => ['seat', 'a5', [new SeatLabel], false],
    'idempotency key min 20 passes' => ['idempotency_key', str_repeat('a', 20), [new IdempotencyKey], true],
    'idempotency key max 64 passes' => ['idempotency_key', str_repeat('A1-b', 16), [new IdempotencyKey], true],
    'idempotency key 19 fails' => ['idempotency_key', str_repeat('a', 19), [new IdempotencyKey], false],
    'idempotency key 65 fails' => ['idempotency_key', str_repeat('a', 65), [new IdempotencyKey], false],
    'idempotency key underscore fails' => ['idempotency_key', str_repeat('a', 19).'_', [new IdempotencyKey], false],
    'ticket code valid 10 chars passes' => ['value', '23456789AB', [new TicketCode], true],
    'ticket code 9 chars fails' => ['value', '23456789A', [new TicketCode], false],
    'ticket code 11 chars fails' => ['value', '23456789ABC', [new TicketCode], false],
    'ticket code ambiguous O fails' => ['value', '23456789AO', [new TicketCode], false],
    'ticket scan valid 36 chars passes' => ['value', 'RC1.'.str_repeat('A2', 16), [new TicketScan], true],
    'ticket scan 35 chars fails' => ['value', 'RC1.'.str_repeat('A', 31), [new TicketScan], false],
    'ticket scan 37 chars fails' => ['value', 'RC1.'.str_repeat('A', 33), [new TicketScan], false],
    'ticket scan wrong prefix fails' => ['value', 'RC2.'.str_repeat('A', 32), [new TicketScan], false],
    'ticket input accepts valid scan' => ['value', 'RC1.'.str_repeat('B7', 16), [new TicketValidationInput], true],
    'ticket input accepts valid code' => ['value', 'ABCDEFGHJK', [new TicketValidationInput], true],
    'ticket input rejects short code' => ['value', 'ABCDE', [new TicketValidationInput], false],
    'ticket input rejects invalid RC1 token' => ['value', 'RC1.SHORT', [new TicketValidationInput], false],
])->group('T-VL-01');

it('accepts unicode names with apostrophe and hyphen and rejects digits or angle brackets', function (): void {
    foreach (['Budi Santoso', "O'Connor-Siti M.A.", 'José Álvarez', 'Åsa', str_repeat('a', 120)] as $valid) {
        $validator = Validator::make(['name' => $valid], ['name' => ['required', 'string', 'max:120', new PersonName]]);
        expect($validator->passes())->toBeTrue();
    }

    foreach (['Budi 123', 'Raka <script>', '-Budi', 'Budi>Santoso', str_repeat('a', 121)] as $invalid) {
        $validator = Validator::make(['name' => $invalid], ['name' => ['required', 'string', 'max:120', new PersonName]]);
        expect($validator->fails())->toBeTrue();
    }
})->group('T-VL-04');

it('rejects empty, oversized, duplicate, and malformed seat selections', function (): void {
    $maxSeats = (int) config('richie_cinema.max_seats_per_booking', 6);

    $rules = [
        'seats' => ['required', 'array', 'min:1', 'max:'.$maxSeats],
        'seats.*' => ['required', 'string', new SeatLabel, 'distinct'],
    ];

    $validSeats = array_map(static fn (int $i): string => 'A'.$i, range(1, $maxSeats));
    expect(Validator::make(['seats' => $validSeats], $rules)->passes())->toBeTrue();

    expect(Validator::make(['seats' => []], $rules)->fails())->toBeTrue();

    $tooManySeats = array_map(static fn (int $i): string => 'A'.$i, range(1, $maxSeats + 1));
    expect(Validator::make(['seats' => $tooManySeats], $rules)->fails())->toBeTrue();

    expect(Validator::make(['seats' => ['A1', 'A1']], $rules)->fails())->toBeTrue();
    expect(Validator::make(['seats' => ['a1']], $rules)->fails())->toBeTrue();
    expect(Validator::make(['seats' => ['A0001']], $rules)->fails())->toBeTrue();
})->group('T-VL-06');

it('accepts HTTPS trailer URLs on whitelisted hosts and rejects unsafe URLs', function (): void {
    $validUrls = [
        'https://youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/dQw4w9WgXcQ',
        'https://vimeo.com/123456789',
        'https://youtu.be/'.str_repeat('a', 255 - strlen('https://youtu.be/')),
    ];

    foreach ($validUrls as $url) {
        expect(Validator::make(['trailer_url' => $url], ['trailer_url' => [new TrailerUrl]])->passes())->toBeTrue();
    }

    $invalidUrls = [
        'http://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'javascript:alert(1)',
        'data:text/html,<script>alert(1)</script>',
        'https://evil.example.com/watch?v=1',
        'https://youtube.com.evil.com/watch?v=1',
        'https://youtube.com@evil.com/watch?v=1',
        'https://www.youtube.com:8443/watch?v=1',
        'https://youtu.be/'.str_repeat('a', 256 - strlen('https://youtu.be/')),
    ];

    foreach ($invalidUrls as $url) {
        expect(Validator::make(['trailer_url' => $url], ['trailer_url' => [new TrailerUrl]])->fails())->toBeTrue();
    }
})->group('T-VL-09', 'T-VL-01');

it('accepts posters from local library and rejects unknown or traversal paths', function (): void {
    $available = PosterChoice::availableFiles();
    expect($available)->not->toBeEmpty();

    $validPoster = $available[0];
    expect(Validator::make(['poster' => $validPoster], ['poster' => [new PosterChoice]])->passes())->toBeTrue()
        ->and(PosterChoice::toPublicPath($validPoster))->toBe('/images/posters/'.$validPoster);

    foreach ([
        'tidak-ada.svg',
        '../favicon.ico',
        '/images/posters/'.$validPoster,
        'sub/'.$validPoster,
        '',
    ] as $invalidPoster) {
        expect(Validator::make(['poster' => $invalidPoster], ['poster' => ['required', new PosterChoice]])->fails())->toBeTrue();
    }
})->group('T-VL-10', 'T-VL-01');

it('validates money values within configured integer bounds', function (): void {
    $min = (int) config('richie_cinema.price_min', 1000);
    $max = (int) config('richie_cinema.price_max', 1000000);

    foreach ([$min, $max, (string) $min, 45000] as $valid) {
        expect(Validator::make(['price' => $valid], ['price' => ['required', new Money]])->passes())->toBeTrue();
    }

    expect(Validator::make(['price' => null], ['price' => ['nullable', new Money]])->passes())->toBeTrue();

    foreach ([$min - 1, $max + 1, 45000.5, '45000.5', '45rb', true, ''] as $invalid) {
        expect(Validator::make(['price' => $invalid], ['price' => ['required', new Money]])->fails())->toBeTrue();
    }
})->group('T-VL-11', 'T-VL-01');

it('rejects 200 KB pathological inputs without ReDoS slowdown', function (): void {
    $start = hrtime(true);

    $hugeLetters = str_repeat('a', 200 * 1024);
    $hugeSlug = str_repeat('a-', 100 * 1024).'!';
    $hugeUrl = 'https://www.youtube.com/'.str_repeat('a', 200 * 1024);

    $cases = [
        ['name' => $hugeLetters, 'rule' => new PersonName],
        ['name' => $hugeSlug, 'rule' => new Slug],
        ['name' => $hugeLetters, 'rule' => new SeatLabel],
        ['name' => $hugeLetters, 'rule' => new IdempotencyKey],
        ['name' => $hugeLetters, 'rule' => new TicketCode],
        ['name' => 'RC1.'.$hugeLetters, 'rule' => new TicketScan],
        ['name' => $hugeLetters, 'rule' => new TicketValidationInput],
        ['name' => $hugeUrl, 'rule' => new TrailerUrl],
    ];

    foreach ($cases as $case) {
        $validator = Validator::make(['field' => $case['name']], ['field' => [$case['rule']]]);
        expect($validator->fails())->toBeTrue();
    }

    $elapsedMs = (hrtime(true) - $start) / 1_000_000;
    expect($elapsedMs)->toBeLessThan(500.0);
})->group('T-VL-16');
