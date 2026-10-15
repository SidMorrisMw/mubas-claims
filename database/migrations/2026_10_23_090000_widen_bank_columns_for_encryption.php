<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ciphertext is longer than the plaintext, so the four encrypted bank
     * columns become TEXT. Nothing is converted here: existing values stay
     * plaintext (and still read correctly) until claims:bank-encrypt runs.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('account_number')->nullable()->change();
            $table->text('account_holder_name')->nullable()->change();
        });

        Schema::table('claims', function (Blueprint $table) {
            $table->text('account_number_snapshot')->nullable()->change();
            $table->text('account_holder_name_snapshot')->nullable()->change();
        });
    }

    /**
     * Only safe when every value fits 255 characters again: run
     * claims:bank-encrypt --decrypt first, or the narrowing can fail or
     * truncate ciphertext.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_number')->nullable()->change();
            $table->string('account_holder_name')->nullable()->change();
        });

        Schema::table('claims', function (Blueprint $table) {
            $table->string('account_number_snapshot')->nullable()->change();
            $table->string('account_holder_name_snapshot')->nullable()->change();
        });
    }
};
