<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The human-readable period label ("September 2025", "Semester 1,
     * 2025/2026") is chosen once at the picker and otherwise only derivable
     * by re-querying the timetable/semester tables — stored here so a draft
     * can be resumed (from the dashboard, or a stale query string) and
     * still show the same label without that round trip.
     */
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->string('period_label')->nullable()->after('period_end');
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropColumn('period_label');
        });
    }
};
