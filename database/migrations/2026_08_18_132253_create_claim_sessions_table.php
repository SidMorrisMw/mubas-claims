<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->enum('source', ['timetable', 'manual']);
            $table->enum('activity_type', ['teaching', 'marking', 'invigilation', 'consultation', 'other']);

            // Populated for timetable-sourced sessions.
            $table->date('session_date')->nullable();
            $table->string('day')->nullable();
            $table->string('time')->nullable();
            $table->string('module_code')->nullable();
            $table->string('module_name')->nullable();
            $table->string('class_code')->nullable();
            $table->string('room')->nullable();
            $table->unsignedBigInteger('semester_id')->nullable();
            $table->string('semester_name')->nullable();

            // Payment is calculated from hours alone — student_count and
            // script_count are recorded for HOD verification only, never multipliers.
            $table->decimal('hours', 5, 2);
            $table->unsignedInteger('student_count')->nullable();
            $table->unsignedInteger('script_count')->nullable();

            $table->text('description')->nullable();
            $table->boolean('confirmed')->default(true);
            $table->text('lecturer_note')->nullable();
            $table->string('evidence_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_sessions');
    }
};
