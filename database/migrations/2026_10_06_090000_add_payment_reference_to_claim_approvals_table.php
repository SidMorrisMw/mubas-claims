<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The payment transaction ID or voucher number Finance attaches when
     * marking a claim as paid, for traceability back to the payroll or
     * bank record. Lives on the Finance approval row, alongside the
     * decision it belongs to, and stays null on HOD and Dean rows and on
     * every Finance rejection.
     *
     * Deliberately not unique: one payroll voucher legitimately covers a
     * batch of claims, and a unique index would reject the second claim
     * in that batch. Indexed instead, so finding every claim paid under a
     * voucher stays a cheap lookup.
     *
     * Rows paid before this existed keep a null reference.
     */
    public function up(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->string('payment_reference', 100)->nullable()->index()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('claim_approvals', function (Blueprint $table) {
            $table->dropIndex(['payment_reference']);
            $table->dropColumn('payment_reference');
        });
    }
};
