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
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->char('code', 10)->unique();
            $table->foreignId('booking_seat_id')->unique()->constrained('booking_seats')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('status', 10)->default('valid');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE tickets ADD CONSTRAINT chk_tickets_status CHECK (status IN ('valid','used'))");
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT chk_tickets_used CHECK ((status = 'used') = (used_at IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
