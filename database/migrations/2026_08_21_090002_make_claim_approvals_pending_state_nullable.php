<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Part C never had a way to record "this claim now sits with the HOD,
     * awaiting a decision" — decision had no nullable/default, and
     * approver_id required a specific user up front. Submission (D2c) is
     * the first thing to actually write claim_approvals rows, and it needs
     * to write one before anyone has decided anything: decided_at was
     * already nullable, clearly anticipating this pending state.
     */
    public function up(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->foreignId('approver_id')->nullable()->change();
            $table->enum('decision', ['approved', 'rejected'])->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->foreignId('approver_id')->nullable(false)->change();
            $table->enum('decision', ['approved', 'rejected'])->nullable(false)->change();
        });
    }
};
