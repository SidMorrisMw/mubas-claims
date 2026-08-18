<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['lecturer', 'hod', 'dean', 'finance', 'admin'])
                ->default('lecturer')
                ->after('password');
            $table->string('timetable_username')->unique()->nullable()->after('role');
            $table->string('department_code')->nullable()->after('timetable_username');
            $table->string('school_code')->nullable()->after('department_code');
            $table->enum('qualification', ['PhD', 'Masters', 'Bachelors', 'Diploma', 'Other'])
                ->nullable()
                ->after('school_code');
            $table->string('bank_name')->nullable()->after('qualification');
            $table->string('account_number')->nullable()->after('bank_name');
            $table->timestamp('synced_at')->nullable()->after('account_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'timetable_username',
                'department_code',
                'school_code',
                'qualification',
                'bank_name',
                'account_number',
                'synced_at',
            ]);
        });
    }
};
