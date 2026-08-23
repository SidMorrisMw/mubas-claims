<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase E: HOD onboarding of part-time lecturers. invite_token gives
     * the HOD's "resend invite" a way to invalidate a previous link even
     * before its own signed expiry — the signed URL itself stays valid on
     * its own terms, but the accept route also checks this token still
     * matches. onboarded_by_id is the audit trail: someone granting access
     * to a system that pays money needs a record of who did it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_token')->nullable()->unique()->after('remember_token');
            $table->timestamp('invited_at')->nullable()->after('invite_token');
            $table->timestamp('invite_accepted_at')->nullable()->after('invited_at');
            $table->foreignId('onboarded_by_id')->nullable()->after('invite_accepted_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('onboarded_by_id');
            $table->dropColumn(['invite_token', 'invited_at', 'invite_accepted_at']);
        });
    }
};
