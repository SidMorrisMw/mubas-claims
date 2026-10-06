<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable, same as decided_at: a pending row has no decision yet, so
     * it has nothing to reference until one is made. Only HOD and Dean
     * rows ever get one, Finance processes payment rather than approving,
     * see Task 1 discussion.
     *
     * Existing decided HOD/Dean rows are backfilled here, in the same
     * APR-{year}-{month}-{sequence} shape ApprovalReferenceGenerator
     * produces for new ones, numbered in the order they were actually
     * decided so the sequence reads as a real chronological history, not
     * an arbitrary one from row id order.
     */
    public function up(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->string('reference')->nullable()->unique()->after('decided_at');
        });

        $this->backfillExistingDecisions();
    }

    public function down(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn('reference');
        });
    }

    protected function backfillExistingDecisions(): void
    {
        $rows = DB::table('claim_approvals')
            ->whereIn('stage', ['hod', 'dean'])
            ->whereNotNull('decision')
            ->whereNotNull('decided_at')
            ->orderBy('decided_at')
            ->get(['id', 'decided_at']);

        $sequenceByPrefix = [];

        foreach ($rows as $row) {
            $decidedAt = \Illuminate\Support\Carbon::parse($row->decided_at);
            $prefix = 'APR-'.$decidedAt->format('Y').'-'.$decidedAt->format('m').'-';

            $sequenceByPrefix[$prefix] = ($sequenceByPrefix[$prefix] ?? 0) + 1;

            DB::table('claim_approvals')
                ->where('id', $row->id)
                ->update(['reference' => $prefix.str_pad((string) $sequenceByPrefix[$prefix], 4, '0', STR_PAD_LEFT)]);
        }
    }
};
