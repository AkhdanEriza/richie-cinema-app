<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('occurred_at');
            $table->string('category', 12);
            $table->string('event', 60);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 20)->nullable();
            // FK to cinemas is added when the cinemas table is created.
            $table->unsignedBigInteger('cinema_id')->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['cinema_id', 'occurred_at']);
            $table->index(['actor_user_id', 'occurred_at']);
            $table->index(['event', 'occurred_at']);
        });

        DB::statement("ALTER TABLE audit_logs ADD CONSTRAINT chk_audit_category CHECK (category IN ('auth','data','security','payment'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
