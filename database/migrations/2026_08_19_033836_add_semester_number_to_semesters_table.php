<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether an academic-year semester (e.g. "2025/2026") is MUBAS's
     * "Semester 1" or "Semester 2" is not derivable from the API — it's set
     * once, by an admin, per semester. Defaults to null; display falls back
     * to the cleaned academic-year name until it's set.
     */
    public function up(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->unsignedTinyInteger('semester_number')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('semesters', function (Blueprint $table) {
            $table->dropColumn('semester_number');
        });
    }
};
