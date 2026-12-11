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
        Schema::create('studios', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('cinema_id')->constrained('cinemas')->restrictOnDelete();
            $table->string('name', 60);
            $table->string('type', 20)->default('regular');
            $table->unsignedSmallInteger('grid_rows');
            $table->unsignedSmallInteger('grid_cols');
            $table->timestamps();

            $table->unique(['cinema_id', 'name']);
            $table->unique(['id', 'cinema_id']);
        });

        DB::statement("ALTER TABLE studios ADD CONSTRAINT chk_studios_type CHECK (type IN ('regular','premier','large_screen'))");
        DB::statement('ALTER TABLE studios ADD CONSTRAINT chk_studios_grid CHECK (grid_rows > 0 AND grid_cols > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('studios');
    }
};
