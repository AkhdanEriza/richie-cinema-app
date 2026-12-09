<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('configures mysql connection timezone to utc', function (): void {
    expect(config('database.connections.mysql.timezone'))->toBe('+00:00');

    /** @var object{tz: string}|null $session */
    $session = DB::selectOne('SELECT @@session.time_zone AS tz');

    expect($session?->tz)->toBe('+00:00');
});

it('configures users table columns, constraints, ulids, and mass-assignment guards', function (): void {
    /** @var list<object{COLUMN_NAME: string, COLUMN_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}> $columns */
    $columns = DB::select(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        ['users'],
    );

    $columnMap = [];
    foreach ($columns as $column) {
        $columnMap[$column->COLUMN_NAME] = $column;
    }

    expect($columnMap)->toHaveKeys([
        'id',
        'ulid',
        'name',
        'email',
        'email_verified_at',
        'password',
        'role',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'locked_at',
        'remember_token',
        'created_at',
        'updated_at',
    ]);

    expect($columnMap['ulid']->COLUMN_TYPE)->toBe('char(26)')
        ->and($columnMap['ulid']->IS_NULLABLE)->toBe('NO')
        ->and($columnMap['name']->COLUMN_TYPE)->toBe('varchar(120)')
        ->and($columnMap['email_verified_at']->COLUMN_TYPE)->toBe('datetime')
        ->and($columnMap['email_verified_at']->IS_NULLABLE)->toBe('YES')
        ->and($columnMap['password']->IS_NULLABLE)->toBe('YES')
        ->and($columnMap['role']->COLUMN_TYPE)->toBe('varchar(20)')
        ->and($columnMap['role']->COLUMN_DEFAULT)->toBe('customer')
        ->and($columnMap['locked_at']->COLUMN_TYPE)->toBe('datetime')
        ->and($columnMap['locked_at']->IS_NULLABLE)->toBe('YES');

    expect((new User)->getFillable())->toBe(['name', 'email', 'password']);

    expect(fn (): User => User::create([
        'name' => 'Blocked Admin',
        'email' => 'blocked@example.com',
        'password' => 'secret-password-1234',
        'role' => UserRole::SuperAdmin->value,
        'locked_at' => now(),
        'ulid' => strtolower((string) Str::ulid()),
    ]))->toThrow(MassAssignmentException::class);

    $user = User::create([
        'name' => 'Test Customer',
        'email' => 'customer@example.com',
        'password' => 'secret-password-1234',
    ]);

    $user->refresh();

    expect($user->id)->toBeInt()
        ->and(Str::isUlid($user->ulid))->toBeTrue()
        ->and($user->role)->toBe(UserRole::Customer)
        ->and($user->locked_at)->toBeNull()
        ->and($user->hasUsablePassword())->toBeTrue();

    $invitedStaff = User::query()->forceCreate([
        'ulid' => strtolower((string) Str::ulid()),
        'name' => 'Invited Admin',
        'email' => 'invited-admin@example.com',
        'password' => null,
        'role' => UserRole::CinemaAdmin,
    ]);

    $invitedStaff->refresh();

    expect($invitedStaff->password)->toBeNull()
        ->and($invitedStaff->hasUsablePassword())->toBeFalse();

    expect(fn (): int => DB::table('users')
        ->where('id', $user->id)
        ->update(['role' => 'invalid_role']))
        ->toThrow(QueryException::class);
});

it('creates audit_logs table with indexes, check constraint, restrict fk, and append-only timestamps', function (): void {
    expect(Schema::hasColumns('audit_logs', [
        'id',
        'occurred_at',
        'category',
        'event',
        'actor_user_id',
        'actor_role',
        'cinema_id',
        'subject_type',
        'subject_id',
        'ip_address',
        'user_agent',
        'request_id',
        'metadata',
        'created_at',
    ]))->toBeTrue()
        ->and(Schema::hasColumn('audit_logs', 'updated_at'))->toBeFalse();

    $indexes = Schema::getIndexes('audit_logs');
    $indexColumns = array_map(static fn (array $index): array => $index['columns'], $indexes);

    expect($indexColumns)->toContain(['cinema_id', 'occurred_at'])
        ->toContain(['actor_user_id', 'occurred_at'])
        ->toContain(['event', 'occurred_at']);

    $actor = User::factory()->withRole(UserRole::CinemaAdmin)->create();

    $log = AuditLog::create([
        'occurred_at' => now(),
        'category' => AuditCategory::Auth,
        'event' => 'auth.login_succeeded',
        'actor_user_id' => $actor->id,
        'actor_role' => $actor->role,
        'cinema_id' => null,
        'subject_type' => User::class,
        'subject_id' => $actor->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PestTestAgent/1.0',
        'request_id' => 'req-123',
        'metadata' => ['method' => 'password'],
    ]);

    $log->refresh();

    expect($log->occurred_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($log->category)->toBe(AuditCategory::Auth)
        ->and($log->actor_role)->toBe(UserRole::CinemaAdmin)
        ->and($log->metadata)->toBe(['method' => 'password'])
        ->and($log->actor?->is($actor))->toBeTrue();

    expect(fn (): ?bool => $actor->delete())->toThrow(QueryException::class);

    expect(fn (): bool => DB::table('audit_logs')->insert([
        'occurred_at' => now(),
        'category' => 'invalid_category',
        'event' => 'auth.unknown',
    ]))->toThrow(QueryException::class);
});

it('drops unused database infrastructure tables while keeping required framework tables', function (): void {
    foreach (['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'passkeys'] as $droppedTable) {
        expect(Schema::hasTable($droppedTable))->toBeFalse();
    }

    foreach (['migrations', 'password_reset_tokens', 'failed_jobs'] as $keptTable) {
        expect(Schema::hasTable($keptTable))->toBeTrue();
    }
});
