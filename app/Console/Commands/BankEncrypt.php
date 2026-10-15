<?php

namespace App\Console\Commands;

use App\Casts\EncryptedBankField;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Converts the stored bank values between plaintext and ciphertext. Writes
 * go through the query builder with the raw value so the model cast does
 * not interfere, and no bank value is ever printed.
 */
class BankEncrypt extends Command
{
    protected $signature = 'claims:bank-encrypt {--dry-run : Count only, write nothing} {--decrypt : Reverse: write plaintext back}';

    protected $description = 'Encrypt (or with --decrypt, restore) account numbers and holder names at rest';

    /** table => encrypted columns */
    protected const TARGETS = [
        'users' => ['account_number', 'account_holder_name'],
        'claims' => ['account_number_snapshot', 'account_holder_name_snapshot'],
    ];

    public function handle(): int
    {
        $decrypt = (bool) $this->option('decrypt');
        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $totals = ['changed' => 0, 'already' => 0, 'empty' => 0];

        foreach (self::TARGETS as $table => $columns) {
            foreach ($columns as $column) {
                $count = ['changed' => 0, 'already' => 0, 'empty' => 0];

                DB::table($table)->select('id', $column)->orderBy('id')->chunkById(500, function ($chunk) use ($table, $column, $decrypt, $dry, &$count) {
                    foreach ($chunk as $row) {
                        $value = $row->{$column};

                        if ($value === null || $value === '') {
                            $count['empty']++;

                            continue;
                        }

                        $plain = EncryptedBankField::decrypted((string) $value);
                        $isEncrypted = $plain !== null;

                        // Already in the wanted state: nothing to do.
                        if ($decrypt ? ! $isEncrypted : $isEncrypted) {
                            $count['already']++;

                            continue;
                        }

                        $count['changed']++;

                        if ($dry) {
                            continue;
                        }

                        $new = $decrypt ? $plain : Crypt::encryptString((string) $value);

                        DB::transaction(fn () => DB::table($table)->where('id', $row->id)->update([$column => $new]));
                    }
                });

                $rows[] = [$table, $column, $count['changed'], $count['already'], $count['empty']];

                foreach ($count as $k => $n) {
                    $totals[$k] += $n;
                }
            }
        }

        $verb = $decrypt ? 'to decrypt' : 'to encrypt';
        $this->table(['Table', 'Column', $dry ? "Rows {$verb}" : 'Rows changed', $decrypt ? 'Already plaintext' : 'Already encrypted', 'Empty'], $rows);
        $this->info(($dry ? 'Dry run, nothing written. ' : '')."Total: {$totals['changed']} ".($dry ? $verb : 'changed').", {$totals['already']} already done, {$totals['empty']} empty.");

        return self::SUCCESS;
    }
}
