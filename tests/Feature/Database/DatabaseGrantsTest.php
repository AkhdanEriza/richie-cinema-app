<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * @return list<string>
 */
function parseGrantShellList(string $script, string $variableName): array
{
    $pattern = sprintf('/^%s="\n(.*?)\n"/ms', preg_quote($variableName, '/'));
    $matched = preg_match($pattern, $script, $matches);

    expect($matched)->toBe(1);

    $lines = preg_split('/\R/', trim($matches[1]));

    return array_values(array_filter(
        is_array($lines) ? array_map('trim', $lines) : [],
        static fn (string $line): bool => $line !== '',
    ));
}

function assertMySqlPermissionDenied(Closure $callback): void
{
    $thrown = null;

    try {
        $callback();
    } catch (PDOException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(PDOException::class);

    $sqlState = $thrown?->errorInfo[0] ?? $thrown?->getCode();
    $driverCode = $thrown?->errorInfo[1] ?? null;

    expect($sqlState)->toBe('42000')
        ->and($driverCode)->toBeIn([1044, 1142]);
}

it('enforces append-only and least-privilege database grants for richie_cinema_app', function (): void {
    /** @var array{host?: mixed, port?: mixed, database?: mixed, password?: mixed} $mysqlConfig */
    $mysqlConfig = config('database.connections.mysql');

    $host = is_string($mysqlConfig['host'] ?? null) ? $mysqlConfig['host'] : '127.0.0.1';
    $port = is_scalar($mysqlConfig['port'] ?? null) ? (string) $mysqlConfig['port'] : '3306';
    $database = is_string($mysqlConfig['database'] ?? null) ? $mysqlConfig['database'] : 'richie_cinema_test';
    $password = is_string($mysqlConfig['password'] ?? null) ? $mysqlConfig['password'] : '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);

    $appPdo = new PDO($dsn, 'richie_cinema_app', $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $appPdo->beginTransaction();

    try {
        $insert = $appPdo->prepare(
            'INSERT INTO audit_logs (occurred_at, category, event, request_id, created_at) VALUES (?, ?, ?, ?, ?)',
        );
        $insert->execute(['2026-12-09 00:00:00', 'auth', 'auth.grant_probe', 'grant-probe-1', '2026-12-09 00:00:00']);

        $insertedId = (int) $appPdo->lastInsertId();
        expect($insertedId)->toBeGreaterThan(0);

        $select = $appPdo->prepare('SELECT event FROM audit_logs WHERE id = ?');
        $select->execute([$insertedId]);
        /** @var array{event: string}|false $row */
        $row = $select->fetch();

        expect($row)->toBe(['event' => 'auth.grant_probe']);

        assertMySqlPermissionDenied(static function () use ($appPdo, $insertedId): void {
            $stmt = $appPdo->prepare('UPDATE audit_logs SET event = ? WHERE id = ?');
            $stmt->execute(['auth.tampered', $insertedId]);
        });

        assertMySqlPermissionDenied(static function () use ($appPdo, $insertedId): void {
            $stmt = $appPdo->prepare('DELETE FROM audit_logs WHERE id = ?');
            $stmt->execute([$insertedId]);
        });

        $userCount = $appPdo->query('SELECT COUNT(*) FROM users')?->fetchColumn();
        expect($userCount)->not->toBeFalse();

        $insertCinema = $appPdo->prepare(
            'INSERT INTO cinemas (slug, name, city, address, is_enabled, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        );
        $insertCinema->execute([
            'grant-probe-cinema',
            'Grant Probe Cinema',
            'Cikarang',
            'Jl. Grant Probe',
            1,
            '2026-12-12 00:00:00',
            '2026-12-12 00:00:00',
        ]);
        $cinemaId = (int) $appPdo->lastInsertId();
        expect($cinemaId)->toBeGreaterThan(0);

        $updateCinema = $appPdo->prepare('UPDATE cinemas SET name = ? WHERE id = ?');
        $updateCinema->execute(['Grant Probe Cinema Updated', $cinemaId]);

        $deleteCinema = $appPdo->prepare('DELETE FROM cinemas WHERE id = ?');
        $deleteCinema->execute([$cinemaId]);

        $insertWebhook = $appPdo->prepare(
            'INSERT INTO payment_webhook_events (event_id, payment_attempt_id, event_type, outcome, payload, received_at, processed_at, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?)',
        );
        $insertWebhook->execute([
            'evt-grant-probe-1',
            'payment.succeeded',
            'processed',
            '{"ok":true}',
            '2026-12-12 00:00:00',
            '2026-12-12 00:00:00',
            '2026-12-12 00:00:00',
        ]);
        $webhookId = (int) $appPdo->lastInsertId();
        expect($webhookId)->toBeGreaterThan(0);

        assertMySqlPermissionDenied(static function () use ($appPdo, $webhookId): void {
            $stmt = $appPdo->prepare('UPDATE payment_webhook_events SET outcome = ? WHERE id = ?');
            $stmt->execute(['ignored_state', $webhookId]);
        });

        assertMySqlPermissionDenied(static function () use ($appPdo, $webhookId): void {
            $stmt = $appPdo->prepare('DELETE FROM payment_webhook_events WHERE id = ?');
            $stmt->execute([$webhookId]);
        });

        $insertCinemaForValidation = $appPdo->prepare(
            'INSERT INTO cinemas (slug, name, city, address, is_enabled, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        );
        $insertCinemaForValidation->execute([
            'grant-probe-val-cinema',
            'Grant Probe Val Cinema',
            'Cikarang',
            'Jl. Probe',
            1,
            '2026-12-12 00:00:00',
            '2026-12-12 00:00:00',
        ]);
        $valCinemaId = (int) $appPdo->lastInsertId();

        $insertValidatorUser = $appPdo->prepare(
            'INSERT INTO users (ulid, name, email, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
        );
        $insertValidatorUser->execute([
            '01j00000000000000000000001',
            'Grant Validator',
            'grant-validator@richie-cinema.example',
            'validator',
            '2026-12-12 00:00:00',
            '2026-12-12 00:00:00',
        ]);
        $valUserId = (int) $appPdo->lastInsertId();

        $insertValidation = $appPdo->prepare(
            'INSERT INTO ticket_validations (ticket_id, validator_user_id, cinema_id, outcome, attempted_at, request_id, created_at) VALUES (NULL, ?, ?, ?, ?, ?, ?)',
        );
        $insertValidation->execute([
            $valUserId,
            $valCinemaId,
            'rejected_not_found',
            '2026-12-12 00:00:00',
            'req-grant-probe-1',
            '2026-12-12 00:00:00',
        ]);
        $validationId = (int) $appPdo->lastInsertId();
        expect($validationId)->toBeGreaterThan(0);

        assertMySqlPermissionDenied(static function () use ($appPdo, $validationId): void {
            $stmt = $appPdo->prepare('UPDATE ticket_validations SET outcome = ? WHERE id = ?');
            $stmt->execute(['accepted', $validationId]);
        });

        assertMySqlPermissionDenied(static function () use ($appPdo, $validationId): void {
            $stmt = $appPdo->prepare('DELETE FROM ticket_validations WHERE id = ?');
            $stmt->execute([$validationId]);
        });
    } finally {
        if ($appPdo->inTransaction()) {
            $appPdo->rollBack();
        }
    }

    assertMySqlPermissionDenied(static function () use ($appPdo): void {
        $appPdo->exec('DROP TABLE audit_logs');
    });

    assertMySqlPermissionDenied(static function () use ($appPdo): void {
        $appPdo->exec('CREATE TABLE unauthorized_grants_probe (id INT PRIMARY KEY)');
    });

    assertMySqlPermissionDenied(static function () use ($appPdo): void {
        $appPdo->query('SELECT COUNT(*) FROM migrations');
    });
})->group('T-DK-11');

it('maps every migrated table in grants.sh and fails when an unmapped table exists', function (): void {
    $grantsScriptPath = base_path('docker/mysql/grants.sh');
    $initUsersScriptPath = base_path('docker/mysql/init/02-create-database-users.sh');
    $ciWorkflowPath = base_path('.github/workflows/ci.yml');

    expect(is_file($grantsScriptPath))->toBeTrue()
        ->and(is_executable($grantsScriptPath))->toBeTrue()
        ->and(is_file($initUsersScriptPath))->toBeTrue()
        ->and(is_executable($initUsersScriptPath))->toBeTrue();

    $grantsScript = (string) file_get_contents($grantsScriptPath);
    $initUsersScript = (string) file_get_contents($initUsersScriptPath);
    $ciWorkflow = (string) file_get_contents($ciWorkflowPath);

    expect($initUsersScript)->not->toMatch('/IDENTIFIED\s+BY\s+\'[^\$\']/i')
        ->and($ciWorkflow)->toContain('sh docker/mysql/init/02-create-database-users.sh')
        ->toContain('sh docker/mysql/grants.sh --apply')
        ->toContain('sh docker/mysql/grants.sh --check');

    $rwTables = parseGrantShellList($grantsScript, 'RW_TABLES');
    $appendOnlyTables = parseGrantShellList($grantsScript, 'APPEND_ONLY_TABLES');
    $noGrantTables = parseGrantShellList($grantsScript, 'NO_GRANT_TABLES');

    $allMapped = array_merge($rwTables, $appendOnlyTables, $noGrantTables);
    expect(count($allMapped))->toBe(count(array_unique($allMapped)));

    $catalogRwTables = [
        'booking_seats',
        'bookings',
        'cinema_staff',
        'cinemas',
        'film_genre',
        'films',
        'genres',
        'payment_attempts',
        'pricing_rules',
        'seats',
        'showtimes',
        'studios',
        'tickets',
    ];

    $expectedAppendOnlyTables = [
        'audit_logs',
        'payment_webhook_events',
        'ticket_validations',
    ];

    foreach ($expectedAppendOnlyTables as $appendOnlyTable) {
        expect($appendOnlyTables)->toContain($appendOnlyTable)
            ->and($rwTables)->not->toContain($appendOnlyTable)
            ->and($noGrantTables)->not->toContain($appendOnlyTable);
    }

    expect($noGrantTables)->toContain('migrations')
        ->and($rwTables)->not->toContain('migrations')
        ->and($appendOnlyTables)->not->toContain('migrations');

    foreach ($catalogRwTables as $catalogTable) {
        expect($rwTables)->toContain($catalogTable)
            ->and($appendOnlyTables)->not->toContain($catalogTable)
            ->and($noGrantTables)->not->toContain($catalogTable);
    }

    /** @var list<object{TABLE_NAME: string}> $rows */
    $rows = DB::select(
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
    );
    $actualTables = array_map(static fn (object $row): string => $row->TABLE_NAME, $rows);

    sort($allMapped);
    sort($actualTables);

    expect($allMapped)->toBe($actualTables);

    $simulatedUnmapped = array_diff(array_merge($actualTables, ['unmapped_example_table']), $allMapped);
    expect($simulatedUnmapped)->toContain('unmapped_example_table');
})->group('T-DK-12');
