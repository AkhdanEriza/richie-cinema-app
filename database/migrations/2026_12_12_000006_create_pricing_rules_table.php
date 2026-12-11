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
        Schema::create('pricing_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cinema_id')->constrained('cinemas')->cascadeOnDelete();
            $table->string('studio_type', 20);
            $table->string('day_type', 10);
            $table->unsignedBigInteger('price');
            $table->timestamps();

            $table->unique(['cinema_id', 'studio_type', 'day_type']);
        });

        DB::statement("ALTER TABLE pricing_rules ADD CONSTRAINT chk_pricing_values CHECK (studio_type IN ('regular','premier','large_screen') AND day_type IN ('weekday','weekend') AND price > 0)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pricing_rules');
    }
};
