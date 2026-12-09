<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('ulid')->nullable()->after('id');
            $table->string('name', 120)->change();
            $table->dateTime('email_verified_at')->nullable()->change();
            $table->string('role', 20)->default('customer')->after('password');
            $table->dateTime('locked_at')->nullable()->after('two_factor_confirmed_at');
        });

        DB::table('users')
            ->whereNull('ulid')
            ->chunkById(100, function (Collection $users): void {
                foreach ($users as $user) {
                    /** @var object{id: int} $user */
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['ulid' => strtolower((string) Str::ulid())]);
                }
            });

        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('ulid')->nullable(false)->unique()->change();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT chk_users_role CHECK (role IN ('customer','validator','cinema_admin','super_admin'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $dropSyntax = DB::getDriverName() === 'mysql' ? 'DROP CHECK' : 'DROP CONSTRAINT';
        DB::statement("ALTER TABLE users {$dropSyntax} chk_users_role");

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn(['ulid', 'role', 'locked_at']);
            $table->string('name', 255)->change();
            $table->timestamp('email_verified_at')->nullable()->change();
        });
    }
};
