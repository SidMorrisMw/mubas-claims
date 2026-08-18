<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A claim covers a date range, not a semester — a lecturer teaching in
     * two concurrent semesters has sessions from both inside one monthly
     * claim, so there is deliberately no semester_id here.
     */
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lecturer_id')->constrained('users');
            $table->enum('period_type', ['monthly', 'semester']);
            $table->date('period_start');
            $table->date('period_end');
            $table->enum('status', ['draft', 'submitted', 'hod_approved', 'dean_approved', 'paid', 'rejected'])->default('draft');

            // Frozen at submission — later rate or bank-detail changes must never alter these.
            $table->enum('qualification_snapshot', ['PhD', 'Masters', 'Bachelors'])->nullable();
            $table->decimal('rate_snapshot', 10, 2)->nullable();
            $table->string('bank_name_snapshot')->nullable();
            $table->string('account_number_snapshot')->nullable();

            $table->decimal('total_hours', 6, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);

            $table->text('lecturer_note')->nullable();
            $table->string('reference')->nullable()->unique();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['lecturer_id', 'status']);
            $table->index(['lecturer_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};
