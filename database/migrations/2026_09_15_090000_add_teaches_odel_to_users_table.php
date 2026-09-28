<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * HOD-set, not self-declared — only the HOD knows which lecturers teach
     * ODeL, consistent with how qualification is already HOD-controlled.
     * Most lecturers never teach ODeL, hence the false default.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('teaches_odel')->default(false)->after('qualification');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('teaches_odel');
        });
    }
};
