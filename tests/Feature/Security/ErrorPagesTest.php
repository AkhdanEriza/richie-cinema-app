<?php

declare(strict_types=1);

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

beforeEach(function (): void {
    Cache::flush();
});

it('renders friendly Inertia error pages for 403, 404, 419, 429, 500, and 503 without leaking technical details', function (): void {
    Route::middleware('web')->get('/_test/errors/403', static function (): never {
        abort(403, 'Internal secret policy reason');
    });

    Route::middleware('web')->get('/_test/errors/419', static function (): never {
        throw new TokenMismatchException('CSRF token mismatch internal detail');
    });

    Route::middleware(['web', 'throttle:1,1'])->get('/_test/errors/429', static fn (): string => 'ok');

    Route::middleware('web')->get('/_test/errors/500', static function (): never {
        throw new RuntimeException('SECRET_SQL_LEAK SELECT * FROM users /var/www/html/app/Models/User.php');
    });

    Route::middleware('web')->get('/_test/errors/503', static function (): never {
        throw new ServiceUnavailableHttpException(60, 'Internal Redis host 10.0.0.5 down');
    });

    // 404
    $notFound = $this->get('/halaman-tidak-ada-a10-test');
    $notFound->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/404')
            ->where('status', 404),
        );
    expect((string) $notFound->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');

    // 403
    $forbidden = $this->get('/_test/errors/403');
    $forbidden->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/403')
            ->where('status', 403),
        );
    expect($forbidden->getContent())->not->toContain('Internal secret policy reason');

    // 419
    $expired = $this->get('/_test/errors/419');
    $expired->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/419')
            ->where('status', 419),
        );
    expect($expired->getContent())->not->toContain('CSRF token mismatch internal detail');

    // 429
    $this->get('/_test/errors/429')->assertOk();
    $tooMany = $this->get('/_test/errors/429');
    $tooMany->assertTooManyRequests()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/429')
            ->where('status', 429)
            ->where('retryAfter', fn (mixed $value): bool => is_int($value) && $value > 0),
        );
    expect((int) $tooMany->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 500 with APP_DEBUG=false
    config(['app.debug' => false]);
    $serverError = $this->get('/_test/errors/500');
    $serverError->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/500')
            ->where('status', 500),
        );

    $serverErrorBody = (string) $serverError->getContent();
    expect((string) $serverError->headers->get('Cache-Control'))->toContain('no-store')
        ->and($serverErrorBody)->not->toContain('SECRET_SQL_LEAK')
        ->and($serverErrorBody)->not->toContain('SELECT *')
        ->and($serverErrorBody)->not->toContain('Stack trace')
        ->and($serverErrorBody)->not->toContain('/var/www/html')
        ->and($serverErrorBody)->not->toContain('RuntimeException');

    // JSON 500 with APP_DEBUG=false also stays safe
    $jsonServerError = $this->getJson('/_test/errors/500');
    $jsonServerError->assertStatus(500);
    $jsonBody = (string) $jsonServerError->getContent();
    expect($jsonBody)->not->toContain('SECRET_SQL_LEAK')
        ->and($jsonBody)->not->toContain('/var/www/html')
        ->and($jsonBody)->not->toContain('"trace"');

    // 503
    $unavailable = $this->get('/_test/errors/503');
    $unavailable->assertServiceUnavailable()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/503')
            ->where('status', 503)
            ->where('retryAfter', 60),
        );
    expect($unavailable->headers->get('Retry-After'))->toBe('60')
        ->and((string) $unavailable->getContent())->not->toContain('10.0.0.5');
})->group('T-SC-09', 'T-UI-09');

it('keeps Laravel debug response untouched when APP_DEBUG is true for 500 errors', function (): void {
    Route::middleware('web')->get('/_test/errors/500-debug', static function (): never {
        throw new RuntimeException('DEBUG_ONLY_EXCEPTION_DETAIL');
    });

    config(['app.debug' => true]);

    $response = $this->get('/_test/errors/500-debug');
    $response->assertStatus(500);

    expect((string) $response->getContent())->toContain('DEBUG_ONLY_EXCEPTION_DETAIL');
})->group('T-SC-09');

it('passes safe internal reloadUrl for non-GET 419 responses and ignores external referers', function (): void {
    Route::middleware('web')->post('/_test/errors/419-post', static function (): never {
        throw new TokenMismatchException('Expired');
    });

    $sameOrigin = $this->from('/settings/profile')
        ->post('/_test/errors/419-post');
    $sameOrigin->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/419')
            ->where('reloadUrl', '/settings/profile'),
        );

    $externalOrigin = $this->withHeaders(['Referer' => 'https://evil.example/phish'])
        ->post('/_test/errors/419-post');
    $externalOrigin->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/419')
            ->where('reloadUrl', '/'),
        );
})->group('T-SC-09', 'T-UI-09');
