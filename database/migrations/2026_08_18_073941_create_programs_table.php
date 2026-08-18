<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Live shape for /programs wasn't verified beyond {data:[...]} — id/code/name
     * are the safe common subset, matching the schools/departments pattern.
     */
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamp('synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
