<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The school-level contact used to notify a Dean once a HOD approves a
     * claim — the "school_dean mapping": lecturer -> department ->
     * school_code -> this. Mirrors departments.email, which plays the same
     * role for notifying a HOD at submission. Not tied to a specific Dean
     * user account, since G2 (the Dean's own review screen) is out of
     * scope here and one may not exist yet.
     */
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('email')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('email');
        });
    }
};
