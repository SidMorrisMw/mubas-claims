<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * MUBAS requires a Bachelors minimum to teach — Diploma and Other are no
     * longer valid. Refuse to narrow the column if any row still uses them.
     */
    public function up(): void
    {
        $invalid = DB::table('users')
            ->whereNotNull('qualification')
            ->whereNotIn('qualification', ['PhD', 'Masters', 'Bachelors'])
            ->count();

        if ($invalid > 0) {
            throw new RuntimeException(
                "Cannot narrow users.qualification: {$invalid} row(s) use Diploma or Other. Resolve them first."
            );
        }

        // MySQL only: SQLite (used in testing) stores this as TEXT with a
        // CHECK constraint that can't be portably narrowed without
        // doctrine/dbal. The Qualification PHP enum already enforces the
        // narrowed set at the application layer everywhere else.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY qualification ENUM('PhD', 'Masters', 'Bachelors') NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY qualification ENUM('PhD', 'Masters', 'Bachelors', 'Diploma', 'Other') NULL");
        }
    }
};
