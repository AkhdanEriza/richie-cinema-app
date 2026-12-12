<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Exceptions\StaleModelException;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\ListQueryRequest;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\User;
use App\Rules\SeatLabel;
use App\Rules\TicketValidationInput;
use App\Support\InputNormalizer;
use App\Support\OptimisticLock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

beforeEach(function (): void {
    Cache::flush();
});

it('enforces boundary lengths on RegisterRequest, ProfileUpdateRequest, PasswordUpdateRequest, and ResendVerificationRequest', function (): void {
    Notification::fake();

    // Name boundary: 120 chars passes, 121 chars fails
    $this->post(route('register.store'), [
        'name' => str_repeat('a', 120),
        'email' => 'batas-nama@example.com',
        'password' => 'sandi aman dua belas',
        'password_confirmation' => 'sandi aman dua belas',
    ])->assertSessionHasNoErrors()->assertRedirect(route('verification.notice', absolute: false));

    $this->post(route('register.store'), [
        'name' => str_repeat('a', 121),
        'email' => 'batas-nama-lebih@example.com',
        'password' => 'sandi aman dua belas',
        'password_confirmation' => 'sandi aman dua belas',
    ])->assertSessionHasErrors('name');

    // ResendVerificationRequest: valid 254-char RFC email passes, 255 and 256 fail
    $valid254Email = str_repeat('a', 64).'@'.str_repeat('b', 62).'.'.str_repeat('c', 62).'.'.str_repeat('d', 59).'.com';
    expect(strlen($valid254Email))->toBe(254);

    $this->post(route('verification.send'), [
        'email' => $valid254Email,
    ])->assertSessionHasNoErrors();

    $this->post(route('verification.send'), [
        'email' => $valid254Email.'x',
    ])->assertSessionHasErrors('email');

    $this->post(route('verification.send'), [
        'email' => $valid254Email.'xy',
    ])->assertSessionHasErrors('email');

    // ProfileUpdateRequest: 120 chars passes, 121 chars fails
    $user = User::factory()->create(['email' => 'profil@example.com']);
    $this->actingAs($user)
        ->patch(route('settings.profile.update'), [
            'name' => str_repeat('b', 120),
            'email' => 'profil@example.com',
        ])->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->patch(route('settings.profile.update'), [
            'name' => str_repeat('b', 121),
            'email' => 'profil@example.com',
        ])->assertSessionHasErrors('name');

    // PasswordUpdateRequest: different from current_password
    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
})->group('T-VL-01');

it('normalizes whitespace, email case, seat labels, slugs, and manual ticket codes before validation', function (): void {
    $requestClass = new class extends BaseFormRequest
    {
        public function authorize(): bool
        {
            return true;
        }

        protected function collapseSpacesFields(): array
        {
            return ['name'];
        }

        protected function emailFields(): array
        {
            return ['email'];
        }

        protected function lowercaseFields(): array
        {
            return ['slug'];
        }

        protected function uppercaseFields(): array
        {
            return ['seats.*'];
        }

        protected function ticketInputFields(): array
        {
            return ['ticket_code', 'ticket_scan'];
        }

        /**
         * @return array<string, list<mixed>>
         */
        public function rules(): array
        {
            return [
                'name' => ['required', 'string'],
                'email' => ['required', 'email:rfc'],
                'slug' => ['required', 'string'],
                'seats' => ['required', 'array'],
                'seats.*' => ['required', 'string', new SeatLabel],
                'ticket_code' => ['required', 'string', new TicketValidationInput],
                'ticket_scan' => ['required', 'string', new TicketValidationInput],
            ];
        }
    };

    Route::post('/_test/b4-normalize', static fn () => response()->json(
        app($requestClass::class)->validated(),
    ));

    $validScan = 'RC1.'.str_repeat('A2', 16);

    $response = $this->postJson('/_test/b4-normalize', [
        'name' => '  Budi    Santoso  ',
        'email' => '  BUDI@EXAMPLE.COM  ',
        'slug' => '  Film-Baru-2026  ',
        'seats' => ['  a5 ', 'b12 '],
        'ticket_code' => '  ab23-cd45 ef  ',
        'ticket_scan' => '  '.$validScan.'  ',
    ]);

    $response->assertOk()->assertExactJson([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'slug' => 'film-baru-2026',
        'seats' => ['A5', 'B12'],
        'ticket_code' => 'AB23CD45EF',
        'ticket_scan' => $validScan,
    ]);
})->group('T-VL-02');

it('strips control characters, preserves newlines only in multiline fields, and normalizes unicode to NFC', function (): void {
    $nfdName = "Jose\u{0301}\x00\x07\n   A\u{0301}lvarez";
    $nfcName = "José\x20Álvarez";

    $singleLine = InputNormalizer::singleLineText($nfdName);
    expect($singleLine)->toBe($nfcName);

    $rawSynopsis = "Baris\x00 pertama\t\nBaris\x07 kedua\r\nBaris ketiga";
    $multiline = InputNormalizer::multilineText($rawSynopsis);
    expect($multiline)->toBe("Baris pertama\nBaris kedua\nBaris ketiga");

    $requestClass = new class extends BaseFormRequest
    {
        public function authorize(): bool
        {
            return true;
        }

        protected function collapseSpacesFields(): array
        {
            return ['title'];
        }

        protected function multilineFields(): array
        {
            return ['synopsis'];
        }

        /**
         * @return array<string, list<string>>
         */
        public function rules(): array
        {
            return [
                'title' => ['required', 'string'],
                'synopsis' => ['required', 'string'],
            ];
        }
    };

    Route::post('/_test/b4-unicode', static fn () => response()->json(
        app($requestClass::class)->validated(),
    ));

    $this->postJson('/_test/b4-unicode', [
        'title' => "Film\x00  Jose\u{0301}",
        'synopsis' => "Paragraf 1\r\nParagraf 2\x1B",
    ])->assertOk()->assertExactJson([
        'title' => 'Film José',
        'synopsis' => "Paragraf 1\nParagraf 2",
    ]);
})->group('T-VL-03');

it('validates password lengths 11, 12, 128, 129, unicode passwords, untrimmed spaces, and compromised passwords', function (): void {
    expect(Validator::make(['password' => str_repeat('a', 11)], ['password' => [Password::default()]])->fails())->toBeTrue()
        ->and(Validator::make(['password' => str_repeat('a', 12)], ['password' => [Password::default()]])->passes())->toBeTrue()
        ->and(Validator::make(['password' => str_repeat('a', 128)], ['password' => [Password::default()]])->passes())->toBeTrue()
        ->and(Validator::make(['password' => str_repeat('a', 129)], ['password' => [Password::default()]])->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'kopi pagi èé'], ['password' => [Password::default()]])->passes())->toBeTrue();

    // BaseFormRequest must never trim leading/trailing spaces on password fields
    Notification::fake();
    $passwordWithSpaces = '  rahasia123'; // 12 chars only because of leading spaces
    $this->post(route('register.store'), [
        'name' => 'Rani Putri',
        'email' => 'rani-spasi@example.com',
        'password' => $passwordWithSpaces,
        'password_confirmation' => $passwordWithSpaces,
    ])->assertSessionHasNoErrors();

    $this->useRealUncompromisedVerifier();
    $leaked = 'password-bocor-sekali-999';
    $sha1 = strtoupper(sha1($leaked));
    $prefix = substr($sha1, 0, 5);
    $suffix = substr($sha1, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/'.$prefix => Http::response("{$suffix}:15\n", 200),
        '*' => Http::response('', 200),
    ]);

    expect(Validator::make(['password' => $leaked], ['password' => [Password::default()]])->fails())->toBeTrue();
})->group('T-VL-05');

it('ignores privileged or calculated fields sent on non-admin requests', function (): void {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Andi Wijaya',
        'email' => 'andi@example.com',
        'password' => 'kopi hangat sore hari',
        'password_confirmation' => 'kopi hangat sore hari',
        'role' => UserRole::SuperAdmin->value,
        'status' => 'active',
        'total_amount' => 999999,
        'user_id' => 1,
        'cinema_id' => 1,
    ])->assertRedirect(route('verification.notice', absolute: false));

    $user = User::query()->where('email', 'andi@example.com')->firstOrFail();
    expect($user->role)->toBe(UserRole::Customer);

    $user->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($user)
        ->patch(route('settings.profile.update'), [
            'name' => 'Andi Baru',
            'email' => 'andi@example.com',
            'role' => UserRole::CinemaAdmin->value,
            'status' => 'locked',
            'total_amount' => 1000,
            'user_id' => 999,
            'cinema_id' => 1,
        ])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Andi Baru')
        ->and($user->role)->toBe(UserRole::Customer)
        ->and($user->locked_at)->toBeNull();
})->group('T-VL-07');

it('falls back to safe defaults when ListQueryRequest receives out-of-whitelist sort, per_page, direction, page, or q', function (): void {
    $listRequestClass = new class extends ListQueryRequest
    {
        public function authorize(): bool
        {
            return true;
        }

        protected function allowedSorts(): array
        {
            return ['created_at', 'title'];
        }
    };

    Route::get('/_test/b4-list', static fn () => response()->json(
        app($listRequestClass::class)->validated(),
    ));

    $this->getJson('/_test/b4-list?sort=password&per_page=500&direction=sideways&page=-5&q=a')
        ->assertOk()
        ->assertExactJson([
            'q' => null,
            'page' => 1,
            'per_page' => 20,
            'sort' => 'created_at',
            'direction' => 'desc',
        ]);

    $this->getJson('/_test/b4-list?sort=title&per_page=50&direction=ASC&page=3&q='.urlencode('  film   bagus  '))
        ->assertOk()
        ->assertExactJson([
            'q' => 'film bagus',
            'page' => 3,
            'per_page' => 50,
            'sort' => 'title',
            'direction' => 'asc',
        ]);
})->group('T-VL-08', 'T-VL-01');

it('never flashes password fields on validation failure', function (): void {
    $this->from(route('register'))
        ->post(route('register.store'), [
            'name' => '123',
            'email' => 'bukan-email',
            'password' => 'rahasia-sangat-panjang',
            'password_confirmation' => 'rahasia-sangat-panjang',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors(['name', 'email']);

    $oldInput = session()->get('_old_input', []);
    expect($oldInput)->not->toHaveKey('password')
        ->and($oldInput)->not->toHaveKey('password_confirmation');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('settings.password.edit'))
        ->put(route('settings.password.update'), [
            'current_password' => 'salah-sekali',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])
        ->assertRedirect(route('settings.password.edit'))
        ->assertSessionHasErrors(['current_password', 'password']);

    $passwordOldInput = session()->get('_old_input', []);
    expect($passwordOldInput)->not->toHaveKey('current_password')
        ->and($passwordOldInput)->not->toHaveKey('password')
        ->and($passwordOldInput)->not->toHaveKey('password_confirmation');
})->group('T-VL-17');

it('rejects oversized arrays and handles deeply nested payloads safely', function (): void {
    $nestedRequestClass = new class extends BaseFormRequest
    {
        public function authorize(): bool
        {
            return true;
        }

        /**
         * @return array<string, list<string>>
         */
        public function rules(): array
        {
            return [
                'items' => ['required', 'array', 'max:5'],
                'items.*' => ['required', 'string', 'max:20'],
            ];
        }
    };

    Route::post('/_test/b4-nested', static fn () => response()->json(
        app($nestedRequestClass::class)->validated(),
    ));

    // Oversized array (> max:5)
    $this->postJson('/_test/b4-nested', [
        'items' => ['a', 'b', 'c', 'd', 'e', 'f'],
    ])->assertUnprocessable();

    // 20-level deeply nested payload does not overflow BaseFormRequest normalization and fails string validation
    $deepPayload = 'leaf';
    for ($i = 0; $i < 20; $i++) {
        $deepPayload = ['nested' => $deepPayload];
    }

    $this->postJson('/_test/b4-nested', [
        'items' => [$deepPayload],
    ])->assertUnprocessable();
})->group('T-VL-19');

it('enforces optimistic locking via OptimisticLock and returns HTTP 409 on stale updated_at', function (): void {
    $film = Film::factory()->create();
    $currentUpdatedAt = $film->updated_at?->toIso8601String();
    expect($currentUpdatedAt)->not->toBeNull();

    // Matching updated_at passes
    OptimisticLock::assertFresh($film, (string) $currentUpdatedAt);

    // Stale updated_at throws StaleModelException
    $staleUpdatedAt = $film->updated_at?->subMinute()->toIso8601String() ?? '';
    expect(fn () => OptimisticLock::assertFresh($film, $staleUpdatedAt))
        ->toThrow(StaleModelException::class, 'Data telah diubah pengguna lain, muat ulang halaman.');

    // HTTP endpoint returns 409 for JSON/Inertia and plain HTTP requests
    Route::post('/_test/b4-optimistic', static function (Request $request) use ($film): mixed {
        $expected = $request->input('updated_at');
        OptimisticLock::assertFresh($film, is_string($expected) ? $expected : '');

        return response()->json(['ok' => true]);
    });

    $this->postJson('/_test/b4-optimistic', [
        'updated_at' => $staleUpdatedAt,
    ])->assertStatus(409)->assertJson([
        'message' => 'Data telah diubah pengguna lain, muat ulang halaman.',
    ]);

    $this->post('/_test/b4-optimistic', [
        'updated_at' => $staleUpdatedAt,
    ])->assertStatus(409)->assertSee('Data telah diubah pengguna lain, muat ulang halaman.');
})->group('T-VL-20');

it('replaces out-of-range catalog date with default without returning 422', function (): void {
    $todayWib = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
    $film = Film::factory()->create([
        'release_date' => $todayWib->subDays(5)->toDateString(),
    ]);
    $cinema = Cinema::factory()->create();

    $pastDate = $todayWib->subDays(2)->toDateString();
    $tooFarDate = $todayWib->addDays(45)->toDateString();

    $this->get(route('films.show', ['film' => $film->slug, 'date' => $pastDate]))->assertOk();
    $this->get(route('films.show', ['film' => $film->slug, 'date' => $tooFarDate]))->assertOk();
    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => 'bukan-tanggal']))->assertOk();
    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => $tooFarDate]))->assertOk();
})->group('T-VL-21');
