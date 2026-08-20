<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `stale` flags a timetable-sourced session that has stopped appearing
     * in the lecturer's live timetable since the draft was created — set
     * only by an explicit "Refresh sessions" reconciliation, never by
     * autosave, and never accompanied by deleting the row: the lecturer's
     * confirmed tick and note must survive until they explicitly drop it.
     *
     * `evidence_filename` keeps the duty evidence upload's original name
     * (the stored path is a random hash) so a resumed draft can still show
     * "Uploaded: <name>" instead of a meaningless generated filename.
     */
    public function up(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->boolean('stale')->default(false)->after('confirmed');
            $table->string('evidence_filename')->nullable()->after('evidence_path');
        });
    }

    public function down(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->dropColumn(['stale', 'evidence_filename']);
        });
    }
};
