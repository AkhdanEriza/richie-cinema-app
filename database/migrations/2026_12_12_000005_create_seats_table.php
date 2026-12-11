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
        Schema::create('seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('studio_id')->constrained('studios')->cascadeOnDelete();
            $table->string('row_label', 3);
            $table->unsignedSmallInteger('number');
            $table->unsignedSmallInteger('grid_row');
            $table->unsignedSmallInteger('grid_col');
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['studio_id', 'row_label', 'number']);
            $table->unique(['studio_id', 'grid_row', 'grid_col']);
            $table->unique(['id', 'studio_id']);
        });

        DB::statement('ALTER TABLE seats ADD CONSTRAINT chk_seats_number CHECK (number > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seats');
    }
};
