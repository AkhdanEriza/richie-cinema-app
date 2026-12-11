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
        Schema::create('films', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('title', 200);
            $table->text('synopsis');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('age_rating', 4);
            $table->date('release_date');
            $table->string('poster_path', 255)->nullable();
            $table->string('trailer_url', 255)->nullable();
            $table->softDeletesDatetime();
            $table->timestamps();

            $table->index('title');
            $table->index('release_date');
        });

        DB::statement("ALTER TABLE films ADD CONSTRAINT chk_films_values CHECK (age_rating IN ('SU','13+','17+','21+') AND duration_minutes > 0)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('films');
    }
};
