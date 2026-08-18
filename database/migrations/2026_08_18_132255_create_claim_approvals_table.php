<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approver_id')->constrained('users');
            $table->enum('stage', ['hod', 'dean', 'finance']);
            $table->enum('decision', ['approved', 'rejected']);
            // Nullable at the schema level on purpose — "comment required on
            // rejection" is a form-level rule, enforced by the approval form
            // request when that screen is built, not a DB constraint here.
            $table->text('comment')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_approvals');
    }
};
