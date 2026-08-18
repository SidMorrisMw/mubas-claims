<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only: a rate change inserts a new row with a later
     * effective_from, it never edits or deletes an existing one.
     */
    public function up(): void
    {
        Schema::create('hourly_rates', function (Blueprint $table) {
            $table->id();
            $table->enum('qualification', ['PhD', 'Masters', 'Bachelors']);
            $table->decimal('rate_per_hour', 10, 2);
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['qualification', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hourly_rates');
    }
};
