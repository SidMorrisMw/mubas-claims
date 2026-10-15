<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BankEncryptCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function seedPlaintext(): array
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();

        // Straight to the table, as legacy rows are: plaintext, already encrypted, null.
        DB::table('users')->where('id', $a->id)->update(['account_number' => '1111222233', 'account_holder_name' => 'Plain Holder']);
        DB::table('users')->where('id', $b->id)->update(['account_number' => Crypt::encryptString('4444555566'), 'account_holder_name' => Crypt::encryptString('Done Holder')]);
        DB::table('users')->where('id', $c->id)->update(['account_number' => null, 'account_holder_name' => null]);

        $claim = Claim::create(['lecturer_id' => $a->id, 'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'draft']);
        DB::table('claims')->where('id', $claim->id)->update(['account_number_snapshot' => '7778889990', 'account_holder_name_snapshot' => 'Snap Holder']);

        return [$a, $b, $c, $claim];
    }

    protected function isCipher(?string $value): bool
    {
        try {
            Crypt::decryptString((string) $value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function test_it_encrypts_plaintext_skips_encrypted_and_leaves_nulls(): void
    {
        [$a, $b, $c, $claim] = $this->seedPlaintext();
        $beforeB = DB::table('users')->where('id', $b->id)->value('account_number');

        $this->artisan('claims:bank-encrypt')->assertSuccessful();

        $this->assertTrue($this->isCipher(DB::table('users')->where('id', $a->id)->value('account_number')));
        $this->assertSame('1111222233', $a->fresh()->account_number);
        $this->assertSame('Plain Holder', $a->fresh()->account_holder_name);
        $this->assertSame($beforeB, DB::table('users')->where('id', $b->id)->value('account_number'));
        $this->assertNull(DB::table('users')->where('id', $c->id)->value('account_number'));
        $this->assertTrue($this->isCipher(DB::table('claims')->where('id', $claim->id)->value('account_number_snapshot')));
        $this->assertSame('7778889990', $claim->fresh()->account_number_snapshot);
    }

    public function test_dry_run_writes_nothing_and_prints_no_values(): void
    {
        $this->seedPlaintext();
        $before = DB::table('users')->orderBy('id')->pluck('account_number')->all();

        $this->artisan('claims:bank-encrypt --dry-run')
            ->expectsOutputToContain('Dry run, nothing written')
            ->doesntExpectOutputToContain('1111222233')
            ->doesntExpectOutputToContain('Plain Holder')
            ->assertSuccessful();

        $this->assertSame($before, DB::table('users')->orderBy('id')->pluck('account_number')->all());
        $this->assertSame('7778889990', DB::table('claims')->value('account_number_snapshot'));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->seedPlaintext();
        $this->artisan('claims:bank-encrypt')->assertSuccessful();

        $first = DB::table('users')->orderBy('id')->pluck('account_number')->all();
        $firstClaims = DB::table('claims')->pluck('account_number_snapshot')->all();

        $this->artisan('claims:bank-encrypt')->expectsOutputToContain('0 changed')->assertSuccessful();

        $this->assertSame($first, DB::table('users')->orderBy('id')->pluck('account_number')->all());
        $this->assertSame($firstClaims, DB::table('claims')->pluck('account_number_snapshot')->all());
    }

    public function test_decrypt_restores_plaintext_and_is_idempotent(): void
    {
        [$a, $b, , $claim] = $this->seedPlaintext();
        $this->artisan('claims:bank-encrypt')->assertSuccessful();

        $this->artisan('claims:bank-encrypt --decrypt')->assertSuccessful();

        $this->assertSame('1111222233', DB::table('users')->where('id', $a->id)->value('account_number'));
        $this->assertSame('4444555566', DB::table('users')->where('id', $b->id)->value('account_number'));
        $this->assertSame('Done Holder', DB::table('users')->where('id', $b->id)->value('account_holder_name'));
        $this->assertSame('7778889990', DB::table('claims')->where('id', $claim->id)->value('account_number_snapshot'));

        $this->artisan('claims:bank-encrypt --decrypt')->expectsOutputToContain('0 changed')->assertSuccessful();
    }
}
