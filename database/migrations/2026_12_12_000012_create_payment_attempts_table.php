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
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->string('method', 20);
            $table->string('status', 12)->default('initiated');
            $table->unsignedBigInteger('amount');
            $table->unsignedTinyInteger('is_active')->nullable()->default(1);
            $table->dateTime('expires_at');
            $table->dateTime('completed_at')->nullable();
            $table->string('gateway_reference', 64)->nullable()->unique();
            $table->string('failure_reason', 120)->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'is_active']);
            $table->index(['booking_id', 'status']);
        });

        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT chk_pa_values CHECK (method IN ('qris','ewallet','virtual_account') AND status IN ('initiated','succeeded','failed','expired') AND amount > 0)");
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT chk_pa_active CHECK ((status = 'initiated' AND is_active = 1) OR (status <> 'initiated' AND is_active IS NULL))");
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT chk_pa_completed CHECK ((status = 'initiated') = (completed_at IS NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
