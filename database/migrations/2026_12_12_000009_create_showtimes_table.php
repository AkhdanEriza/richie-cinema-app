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
        Schema::create('showtimes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('cinema_id');
            $table->unsignedBigInteger('studio_id');
            $table->foreignId('film_id')->constrained('films')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedBigInteger('price_per_seat');
            $table->softDeletesDatetime();
            $table->timestamps();

            $table->foreign(['studio_id', 'cinema_id'])->references(['id', 'cinema_id'])->on('studios')->restrictOnDelete();
            $table->unique(['id', 'cinema_id']);
            $table->unique(['id', 'studio_id']);
            $table->index(['cinema_id', 'starts_at']);
            $table->index(['film_id', 'starts_at']);
            $table->index(['studio_id', 'starts_at', 'ends_at']);
        });

        DB::statement('ALTER TABLE showtimes ADD CONSTRAINT chk_showtimes_values CHECK (ends_at > starts_at AND price_per_seat > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('showtimes');
    }
};
