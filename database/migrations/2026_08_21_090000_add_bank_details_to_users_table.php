<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bank_name and account_number already exist (Part C role fields).
     * branch and account_holder_name complete the four fields Malawian
     * bank details need — all four are required together, enforced at the
     * request layer, never partially filled.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bank_branch')->nullable()->after('bank_name');
            $table->string('account_holder_name')->nullable()->after('account_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bank_branch', 'account_holder_name']);
        });
    }
};
