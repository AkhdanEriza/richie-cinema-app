<?php

declare(strict_types=1);

use App\Concerns\PasswordValidationRules;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\User;
use App\Rules\PersonName;
use App\Support\AuditLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * @return array<int, mixed>
 */
function makePasswordRules(?string $email = null, ?string $name = null): array
{
    $helper = new class
    {
        use PasswordValidationRules;

        /**
         * @return array<int, mixed>
         */
        public function rules(?string $email, ?string $name): array
        {
            return $this->passwordRules($email, $name, confirmed: false);
        }
    };

    return $helper->rules($email, $name);
}

it('rejects passwords shorter than 12 characters, longer than 128 characters, compromised passwords, and identity-containing passwords', function (): void {
    $shortValidator = Validator::make(
        ['password' => str_repeat('a', 11)],
        ['password' => [Password::default()]],
    );
    expect($shortValidator->fails())->toBeTrue();

    $longValidator = Validator::make(
        ['password' => str_repeat('a', 129)],
        ['password' => [Password::default()]],
    );
    expect($longValidator->fails())->toBeTrue();

    $identityEmailValidator = Validator::make(
        ['password' => 'sandi budi.santoso satu'],
        ['password' => makePasswordRules('budi.santoso@example.com', 'Budi Santoso')],
    );
    expect($identityEmailValidator->fails())->toBeTrue();

    $identityNameValidator = Validator::make(
        ['password' => 'rahasia Budi Santoso aman'],
        ['password' => makePasswordRules('akun@example.com', 'Budi Santoso')],
    );
    expect($identityNameValidator->fails())->toBeTrue();

    $this->useRealUncompromisedVerifier();

    $leakedPassword = 'password-bocor-sekali-123';
    $sha1 = strtoupper(sha1($leakedPassword));
    $prefix = substr($sha1, 0, 5);
    $suffix = substr($sha1, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/'.$prefix => Http::response("{$suffix}:42\n", 200),
        '*' => Http::response('', 200),
    ]);

    $compromisedValidator = Validator::make(
        ['password' => $leakedPassword],
        ['password' => [Password::default()]],
    );
    expect($compromisedValidator->fails())->toBeTrue();
})->group('T-AU-04');

it('fails open with warning log when uncompromised password service is unavailable', function (): void {
    $this->useRealUncompromisedVerifier();
    Log::spy();

    $secretCandidate = 'kopi susu hangat unik 99';

    Http::fake([
        'https://api.pwnedpasswords.com/*' => Http::response('Service Unavailable', 503),
    ]);

    $httpErrorValidator = Validator::make(
        ['password' => $secretCandidate],
        ['password' => [Password::default()]],
    );
    expect($httpErrorValidator->passes())->toBeTrue();

    Http::fake([
        'https://api.pwnedpasswords.com/*' => static function (): never {
            throw new ConnectionException('Connection timed out');
        },
    ]);

    $exceptionValidator = Validator::make(
        ['password' => $secretCandidate],
        ['password' => [Password::default()]],
    );
    expect($exceptionValidator->passes())->toBeTrue();

    Log::shouldHaveReceived('warning')
        ->twice()
        ->withArgs(static fn (string $message, array $context): bool => ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), $secretCandidate));
})->group('T-AU-04');

it('accepts 12-character passwords with spaces and unicode without composition rules and 128-character passwords', function (): void {
    $unicodeTwelve = 'kopi pagi èé';
    expect(mb_strlen($unicodeTwelve))->toBe(12);

    $twelveValidator = Validator::make(
        ['password' => $unicodeTwelve],
        ['password' => [Password::default()]],
    );
    expect($twelveValidator->passes())->toBeTrue();

    $maxValidator = Validator::make(
        ['password' => str_repeat('k', 128)],
        ['password' => [Password::default()]],
    );
    expect($maxValidator->passes())->toBeTrue();
})->group('T-AU-05');

it('stores argon2id password hashes and enforces secure auth and session defaults', function (): void {
    expect(defined('PASSWORD_ARGON2ID'))->toBeTrue();

    $user = User::factory()->create([
        'password' => 'kopi hangat sore hari',
    ]);

    $user->refresh();

    expect($user->password)->toStartWith('$argon2id$')
        ->and($user->password)->toContain(sprintf(
            'm=%d,t=%d,p=%d',
            config('hashing.argon.memory'),
            config('hashing.argon.time'),
            config('hashing.argon.threads'),
        ))
        ->and(config('hashing.driver'))->toBe('argon2id')
        ->and(config('hashing.argon.verify'))->toBeTrue()
        ->and(config('auth.password_timeout'))->toBe(900);

    $hashingFile = (string) file_get_contents(config_path('hashing.php'));
    $sessionFile = (string) file_get_contents(config_path('session.php'));

    expect($hashingFile)
        ->toContain("env('HASH_MEMORY_KIB', 65536)")
        ->toContain("env('HASH_TIME', 3)")
        ->toContain("env('HASH_THREADS', 1)")
        ->and($sessionFile)
        ->toContain("env('SESSION_ENCRYPT', true)")
        ->and(config('session.encrypt'))->toBeTrue();
})->group('T-AU-07');

it('logs audit events and redacts sensitive metadata and values', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $logger = app(AuditLogger::class);

    $request = Request::create('/login', 'POST', server: [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_USER_AGENT' => 'RichieTestBrowser/1.0',
    ]);
    $request->attributes->set('request_id', 'req-audit-01');

    $log = $logger->log(
        category: AuditCategory::Auth,
        event: 'auth.login_failed',
        actor: $actor,
        subjectType: User::class,
        subjectId: $actor->id,
        request: $request,
        metadata: [
            'email_hmac' => $logger->emailHmac('Budi@Example.com '),
            'password' => 'super-secret-password',
            'nested' => [
                'recovery_code' => 'ABC-123',
                'two_factor_secret' => 'SECRETKEY',
                'hashed_val' => '$argon2id$v=19$m=1024,t=1,p=1$abc',
                'qr_payload' => 'RC1.ABCDEFGHJKLMNPQRSTUVWXYZ234567',
                'safe_note' => 'attempt_1',
            ],
        ],
    );

    expect($logger->emailHmac('budi@example.com'))->toBe($logger->emailHmac('BUDI@example.com'))
        ->and($logger->emailHmac('budi@example.com'))->not->toContain('budi@example.com')
        ->and($log->category)->toBe(AuditCategory::Auth)
        ->and($log->actor_role)->toBe(UserRole::SuperAdmin)
        ->and($log->request_id)->toBe('req-audit-01')
        ->and($log->metadata)->toBe([
            'email_hmac' => $logger->emailHmac('budi@example.com'),
            'password' => '[REDACTED]',
            'nested' => [
                'recovery_code' => '[REDACTED]',
                'two_factor_secret' => '[REDACTED]',
                'hashed_val' => '[REDACTED]',
                'qr_payload' => '[REDACTED]',
                'safe_note' => 'attempt_1',
            ],
        ]);
});

it('validates person names according to PersonName rule', function (): void {
    $validNames = [
        'Budi Santoso',
        "O'Connor-Siti M.A.",
        'José Álvarez',
    ];

    foreach ($validNames as $name) {
        $validator = Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:120', new PersonName]]);
        expect($validator->passes())->toBeTrue();
    }

    $invalidNames = [
        'Budi 123',
        '<script>alert(1)</script>',
        '-Budi',
        "Budi\nSantoso",
        "Budi\n",
        "Budi\tSantoso",
        str_repeat('a', 121),
    ];

    foreach ($invalidNames as $name) {
        $validator = Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:120', new PersonName]]);
        expect($validator->fails())->toBeTrue();
    }
});
