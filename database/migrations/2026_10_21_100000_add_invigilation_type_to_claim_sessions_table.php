<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What kind of sitting an invigilation duty was (exam, deferred or
     * supplementary). Null on every other activity type, and on claims
     * submitted before it existed.
     */
    public function up(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->string('invigilation_type')->nullable()->after('activity_type');
        });
    }

    public function down(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->dropColumn('invigilation_type');
        });
    }
};
