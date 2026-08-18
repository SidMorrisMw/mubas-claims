<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_lecturers', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('teacher_name')->nullable();
            $table->string('email')->nullable();
            $table->string('department_code')->nullable();
            $table->string('department_code_2')->nullable();
            $table->json('modules')->nullable();
            $table->timestamp('synced_at')->nullable();

            $table->index('department_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_lecturers');
    }
};
