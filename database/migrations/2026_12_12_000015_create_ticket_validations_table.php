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
        Schema::create('ticket_validations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->restrictOnDelete();
            $table->foreignId('validator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('cinema_id')->constrained('cinemas')->restrictOnDelete();
            $table->string('outcome', 30);
            $table->dateTime('attempted_at');
            $table->string('request_id', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['cinema_id', 'attempted_at']);
            $table->index(['ticket_id']);
        });

        DB::statement("ALTER TABLE ticket_validations ADD CONSTRAINT chk_tv_outcome CHECK (outcome IN ('accepted','rejected_invalid_token','rejected_not_found','rejected_already_used','rejected_not_valid','rejected_outside_window'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_validations');
    }
};
