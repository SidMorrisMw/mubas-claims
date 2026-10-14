<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * app_settings holds admin-editable values that are not rates (today only
     * scripts_per_hour). No row is seeded: code supplies the default.
     *
     * claims.scripts_per_hour_snapshot is frozen at submission, like
     * rate_snapshot. NULL means the claim was submitted before marking was
     * calculated from scripts, so its stored hours are used exactly as before.
     */
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->string('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('claims', function (Blueprint $table) {
            $table->unsignedSmallInteger('scripts_per_hour_snapshot')->nullable()->after('rate_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropColumn('scripts_per_hour_snapshot');
        });

        Schema::dropIfExists('app_settings');
    }
};
