<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Set when a lecturer removes a returned claim from their own list, or
     * when a newer claim for the same period replaces it. Only the
     * lecturer's lists read it; reviewers and totals never do. Nullable, so
     * existing claims are untouched.
     */
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
