<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Part C only snapshotted bank_name and account_number — branch and
     * account_holder_name are the other two of the four bank-detail fields
     * a claim must freeze at submission, for the same reason: a lecturer
     * changing their bank details later must never alter a claim already
     * in the approval chain.
     */
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->string('bank_branch_snapshot')->nullable()->after('bank_name_snapshot');
            $table->string('account_holder_name_snapshot')->nullable()->after('account_number_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropColumn(['bank_branch_snapshot', 'account_holder_name_snapshot']);
        });
    }
};
