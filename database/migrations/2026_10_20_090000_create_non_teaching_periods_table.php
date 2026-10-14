<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * University-wide date ranges with no teaching (public holidays,
     * midsemester break, study week). A holiday is a period whose start
     * equals its end. Deliberately no semester column: two semesters run
     * concurrently on one shared timetable.
     */
    public function up(): void
    {
        Schema::create('non_teaching_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('non_teaching_periods');
    }
};
