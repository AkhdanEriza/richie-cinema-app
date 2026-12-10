<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

it('pins explicit image tags without latest in dockerfile and compose', function () {
    $dockerfile = file_get_contents(base_path('docker/php/Dockerfile'));
    $compose = file_get_contents(base_path('docker-compose.yml'));

    expect($dockerfile)->not->toBeFalse()
        ->toContain('AS runtime')
        ->toContain('SESSION_ENCRYPT=false npm run build')
        ->not->toMatch('/^FROM\s+[^\s:]+:latest\b/m');

    expect($compose)->not->toBeFalse()
        ->not->toMatch('/image:\s*[^\s]+:latest\b/');
})->group('T-DK-01');

it('configures non-root user in runtime dockerfile stage', function () {
    $dockerfile = file_get_contents(base_path('docker/php/Dockerfile'));

    expect($dockerfile)->not->toBeFalse()
        ->toContain('ARG UID=10001')
        ->toContain('ARG GID=10001')
        ->toContain('USER app');
})->group('T-DK-02');

it('excludes development files in dockerignore and runtime stage', function () {
    $dockerignore = file_get_contents(base_path('.dockerignore'));
    $dockerfile = file_get_contents(base_path('docker/php/Dockerfile'));

    expect($dockerignore)->not->toBeFalse()
        ->toContain('.env')
        ->toContain('node_modules')
        ->toContain('tests')
        ->toContain('vendor');

    expect($dockerfile)->not->toBeFalse();

    $runtimeStage = strstr((string) $dockerfile, 'FROM php-base AS runtime');
    $runtimeOnly = $runtimeStage !== false
        ? strstr($runtimeStage, 'FROM php-base AS dev', before_needle: true)
        : false;

    expect($runtimeOnly)->not->toBeFalse()
        ->not->toContain('node-base')
        ->not->toContain('/usr/bin/composer')
        ->not->toContain('COPY --chown=app:app tests')
        ->not->toContain('COPY --chown=app:app . .');
})->group('T-DK-03');

it('loads required php extensions with argon2id and utc timezone', function () {
    $requiredExtensions = [
        'pdo_mysql',
        'bcmath',
        'intl',
        'pcntl',
        'zip',
        'redis',
        'Zend OPcache',
    ];

    foreach ($requiredExtensions as $extension) {
        expect(extension_loaded($extension))->toBeTrue();
    }

    expect(defined('PASSWORD_ARGON2ID'))->toBeTrue()
        ->and(ini_get('date.timezone'))->toBe('UTC')
        ->and(filter_var(ini_get('expose_php'), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
})->group('T-DK-04');

it('connects to mysql test database, redis, and health endpoint', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql');

    /** @var object{db: string, tz: string, collation: string}|null $session */
    $session = DB::selectOne('SELECT DATABASE() AS db, @@session.time_zone AS tz, @@collation_connection AS collation');

    expect($session)->not->toBeNull()
        ->and($session?->db)->toBe('richie_cinema_test')
        ->and($session?->tz)->toBe('+00:00')
        ->and($session?->collation)->toStartWith('utf8mb4');

    $pong = Redis::connection()->ping();
    expect($pong === true || str_contains((string) $pong, 'PONG'))->toBeTrue();

    $this->get('/up')->assertOk();
})->group('T-DK-05', 'AC-07');
