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
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->char('code', 8)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('cinema_id');
            $table->unsignedBigInteger('showtime_id');
            $table->string('status', 20)->default('pending_payment');
            $table->unsignedTinyInteger('seat_count');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('total_amount');
            $table->unsignedTinyInteger('is_pending')->nullable()->default(1);
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->timestamps();

            $table->foreign(['showtime_id', 'cinema_id'])
                ->references(['id', 'cinema_id'])
                ->on('showtimes')
                ->restrictOnDelete();
            $table->unique(['id', 'showtime_id']);
            $table->unique(['user_id', 'showtime_id', 'is_pending']);

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['cinema_id', 'status', 'paid_at']);
            $table->index(['showtime_id', 'status']);
            $table->index(['status', 'paid_at']);
        });

        DB::statement("ALTER TABLE bookings ADD CONSTRAINT chk_bookings_status CHECK (status IN ('pending_payment','paid','expired','cancelled'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT chk_bookings_amounts CHECK (seat_count >= 1 AND unit_price > 0 AND total_amount = seat_count * unit_price)');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT chk_bookings_pending CHECK ((status = 'pending_payment' AND is_pending = 1) OR (status <> 'pending_payment' AND is_pending IS NULL))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT chk_bookings_stamps CHECK (((status = 'paid') = (paid_at IS NOT NULL)) AND ((status = 'cancelled') = (cancelled_at IS NOT NULL)) AND ((status = 'expired') = (expired_at IS NOT NULL)))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
