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
        Schema::create('booking_seats', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('showtime_id');
            $table->unsignedBigInteger('studio_id');
            $table->unsignedBigInteger('seat_id');
            $table->unsignedTinyInteger('is_active')->nullable()->default(1);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->foreign(['booking_id', 'showtime_id'])
                ->references(['id', 'showtime_id'])
                ->on('bookings')
                ->restrictOnDelete();
            $table->foreign(['seat_id', 'studio_id'])
                ->references(['id', 'studio_id'])
                ->on('seats')
                ->restrictOnDelete();
            $table->foreign(['showtime_id', 'studio_id'])
                ->references(['id', 'studio_id'])
                ->on('showtimes')
                ->restrictOnDelete();

            $table->unique(['showtime_id', 'seat_id', 'is_active']);
            $table->index(['showtime_id', 'is_active']);
            $table->index(['booking_id']);
            $table->index(['is_active', 'expires_at']);
        });

        DB::statement('ALTER TABLE booking_seats ADD CONSTRAINT chk_bs_active CHECK ((is_active = 1 AND released_at IS NULL) OR (is_active IS NULL AND released_at IS NOT NULL))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_seats');
    }
};
