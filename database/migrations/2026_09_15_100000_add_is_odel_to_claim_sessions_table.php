<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Distinguishes a manually-entered ODeL contact session from an
     * ordinary manual duty (marking/invigilation/consultation/other) —
     * both share source=manual. A boolean flag, not a new activity_type
     * enum value: activity_type is a native MySQL enum, so adding a case
     * would need an ALTER MODIFY touching its existing definition; this
     * is purely additive, the same shape as the `stale` column above.
     * Paid at the same rate as everything else — no separate amount logic
     * reads this column, it only changes how a session is labelled and
     * grouped for HOD review and the PDF.
     */
    public function up(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->boolean('is_odel')->default(false)->after('activity_type');
        });
    }

    public function down(): void
    {
        Schema::table('claim_sessions', function (Blueprint $table) {
            $table->dropColumn('is_odel');
        });
    }
};
