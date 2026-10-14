<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A lecturer can still claim a timetable session that falls in a
     * non-teaching period by giving a reason. The period name is stored
     * with it so a submitted claim stays frozen if the period is later
     * renamed or removed.
     */
    public function up(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->string('override_reason', 255)->nullable();
            $table->string('override_period_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->dropColumn(['override_reason', 'override_period_name']);
        });
    }
};
