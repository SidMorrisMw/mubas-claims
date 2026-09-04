<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records that a reviewer has opened a claim's detail page — the
     * evidence bulk approval leans on to prove a claim was actually read,
     * and part of the audit trail regardless of bulk approval: a record
     * that the approver looked at the claim before deciding it.
     */
    public function up(): void
    {
        Schema::create('claim_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at');

            $table->unique(['claim_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_views');
    }
};
