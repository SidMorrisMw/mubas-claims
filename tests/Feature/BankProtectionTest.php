<?php

namespace Tests\Feature;

use App\Casts\EncryptedBankField;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\BankDetailsChangedMail;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\School;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Account numbers and holder names are encrypted at rest, masked outside
 * the few places that need them, and a change is reported to the user.
 */
class BankProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected const NUMBER = '1234567890';

    protected const HOLDER = 'Grace Phiri';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');
        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => UserRole::Lecturer, 'department_code' => 'CS', 'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri',
            'account_number' => self::NUMBER, 'account_holder_name' => self::HOLDER,
        ]);
    }

    protected function raw(string $table, int $id, string $column): ?string
    {
        return DB::table($table)->where('id', $id)->value($column);
    }

    /** A claim at Finance whose snapshot was written through the model. */
    protected function claimAtFinance(User $lecturer): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026', 'status' => 'draft',
        ]);

        // Through the model, as the submission service does.
        $claim->forceFill([
            'status' => 'dean_approved', 'reference' => 'CLM-2026-10-0001',
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000, 'total_hours' => 5, 'total_amount' => 40000,
            'bank_name_snapshot' => $lecturer->bank_name, 'bank_branch_snapshot' => $lecturer->bank_branch,
            'account_number_snapshot' => $lecturer->account_number, 'account_holder_name_snapshot' => $lecturer->account_holder_name,
            'submitted_at' => now(),
        ]);
        Claim::withoutEvents(fn () => $claim->save());

        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Finance, 'decision' => null]);

        return $claim->fresh();
    }

    // The cast

    public function test_values_are_ciphertext_in_the_database_and_plaintext_on_the_model(): void
    {
        $user = $this->lecturer();

        foreach (['account_number' => self::NUMBER, 'account_holder_name' => self::HOLDER] as $column => $plain) {
            $stored = $this->raw('users', $user->id, $column);

            $this->assertNotSame($plain, $stored);
            $this->assertStringNotContainsString($plain, (string) $stored);
            $this->assertSame($plain, Crypt::decryptString($stored));
            $this->assertSame($plain, $user->fresh()->{$column});
        }

        // The other two stay readable in the database.
        $this->assertSame('National Bank of Malawi', $this->raw('users', $user->id, 'bank_name'));
        $this->assertSame('Chichiri', $this->raw('users', $user->id, 'bank_branch'));
    }

    public function test_legacy_plaintext_rows_still_read_correctly(): void
    {
        $user = $this->lecturer();
        DB::table('users')->where('id', $user->id)->update(['account_number' => '5550001111', 'account_holder_name' => 'Old Plain']);

        $fresh = $user->fresh();
        $this->assertSame('5550001111', $fresh->account_number);
        $this->assertSame('Old Plain', $fresh->account_holder_name);
        $this->assertTrue($fresh->hasBankDetails());
    }

    public function test_a_value_is_never_encrypted_twice_and_an_unchanged_save_keeps_the_ciphertext(): void
    {
        $user = $this->lecturer();
        $stored = $this->raw('users', $user->id, 'account_number');

        $user = $user->fresh();
        $user->account_number = $stored; // already ciphertext
        $user->save();
        $this->assertSame($stored, $this->raw('users', $user->id, 'account_number'));
        $this->assertSame(self::NUMBER, $user->fresh()->account_number);

        $user->account_number = self::NUMBER; // same plaintext
        $this->assertFalse($user->isDirty('account_number'));
    }

    public function test_null_and_empty_values_are_left_alone(): void
    {
        $user = $this->lecturer(['account_number' => null, 'account_holder_name' => '']);

        $this->assertNull($this->raw('users', $user->id, 'account_number'));
        $this->assertSame('', $this->raw('users', $user->id, 'account_holder_name'));
    }

    // Snapshots, PDF, Finance, CSV

    public function test_the_snapshot_at_submit_is_encrypted_and_the_pdf_shows_the_number(): void
    {
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        TimetableLecturer::create(['username' => 'gphiri', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'status' => 'active']);
        HourlyRate::create(['qualification' => 'Bachelors', 'rate_per_hour' => 8000, 'effective_from' => '2025-01-01', 'created_by' => User::factory()->admin()->create()->id]);

        $lecturer = $this->lecturer(['timetable_username' => 'gphiri']);

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-11-01|2026-11-30|November 2026']))->assertOk();
        $claim = Claim::sole();
        $claim->sessions()->create(['source' => 'manual', 'hours' => 3, 'confirmed' => true, 'activity_type' => 'consultation', 'description' => 'Consulting']);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))->assertRedirect(route('lecturer.dashboard'));

        $claim = $claim->fresh();
        $this->assertSame('submitted', $claim->status->value);

        $stored = $this->raw('claims', $claim->id, 'account_number_snapshot');
        $this->assertStringNotContainsString(self::NUMBER, $stored);
        $this->assertSame(self::NUMBER, Crypt::decryptString($stored));
        $this->assertSame(self::HOLDER, Crypt::decryptString($this->raw('claims', $claim->id, 'account_holder_name_snapshot')));
        $this->assertSame(self::NUMBER, $claim->account_number_snapshot);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
        $this->assertStringContainsString(self::NUMBER, $html);
    }

    public function test_finance_page_and_payment_csv_show_full_values(): void
    {
        $claim = $this->claimAtFinance($this->lecturer());
        $this->assertStringNotContainsString(self::NUMBER, $this->raw('claims', $claim->id, 'account_number_snapshot'));

        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $this->actingAs($finance)->get(route('finance.approvals.show', $claim))
            ->assertOk()->assertSee(self::NUMBER)->assertSee(self::HOLDER);

        $csv = $this->actingAs($finance)->get(route('finance.exports.paymentRun'))->assertOk()->streamedContent();
        $this->assertStringContainsString(self::NUMBER, $csv);
    }

    public function test_hod_dean_and_admin_views_never_show_the_full_number_or_holder(): void
    {
        $lecturer = $this->lecturer();
        $claim = $this->claimAtFinance($lecturer);
        Claim::withoutEvents(fn () => Claim::whereKey($claim->id)->update(['status' => 'submitted']));
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod, 'decision' => null]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);
        $admin = User::factory()->admin()->create();

        $pages = [
            [$hod, route('hod.approvals')], [$hod, route('hod.approvals.show', $claim)],
            [$hod, route('hod.lecturers.show', $lecturer)], [$hod, route('hod.lecturers.onboarded')],
            [$dean, route('dean.approvals')],
            [$admin, route('admin.users.index')], [$admin, route('admin.users.edit', $lecturer)], [$admin, route('admin.audit.index')],
        ];

        foreach ($pages as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->getContent();

            $this->assertStringNotContainsString(self::NUMBER, $html, "{$url} shows the account number");
            $this->assertStringNotContainsString(self::HOLDER, $html, "{$url} shows the holder name");
        }
    }

    public function test_the_mask_keeps_only_the_last_four_digits(): void
    {
        $this->assertSame('••••••7890', EncryptedBankField::mask('1234 5678 90'));
        $this->assertSame('••••••7890', $this->lecturer()->maskedAccountNumber());
        $this->assertNull(EncryptedBankField::mask(null));
    }

    // Change notice

    public function test_a_bank_change_sends_one_email_and_one_audit_entry_without_values(): void
    {
        Mail::fake();
        $lecturer = $this->lecturer();
        Mail::assertNothingSent();

        $this->actingAs($lecturer)->patch(route('profile.bankDetails.update'), [
            'bank_name' => 'Standard Bank', 'bank_branch' => 'Chichiri',
            'account_number' => '9998887776', 'account_holder_name' => self::HOLDER,
        ])->assertSessionHasNoErrors();

        Mail::assertSent(BankDetailsChangedMail::class, 1);
        Mail::assertSent(BankDetailsChangedMail::class, function ($mail) use ($lecturer) {
            $html = $mail->render();

            return $mail->hasTo($lecturer->email)
                && str_contains($html, '15 Nov 2026, 12:00')
                && str_contains($html, 'contact the administrator')
                && ! str_contains($html, '9998887776') && ! str_contains($html, 'Standard Bank')
                && ! str_contains($html, self::NUMBER) && ! str_contains($html, self::HOLDER);
        });

        $entry = AuditEntry::where('action', 'user.bank_changed')->sole();
        $this->assertSame($lecturer->id, $entry->meta['user_id']);
        $this->assertEqualsCanonicalizing(['bank_name', 'account_number'], $entry->meta['fields']);

        $dump = json_encode($entry->toArray());
        foreach (['9998887776', 'Standard Bank', self::NUMBER, self::HOLDER, 'National Bank'] as $value) {
            $this->assertStringNotContainsString($value, $dump);
        }
    }

    public function test_first_time_entry_of_bank_details_sends_nothing(): void
    {
        Mail::fake();
        $lecturer = $this->lecturer(['bank_name' => null, 'bank_branch' => null, 'account_number' => null, 'account_holder_name' => null]);

        $this->actingAs($lecturer)->patch(route('profile.bankDetails.update'), [
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri',
            'account_number' => self::NUMBER, 'account_holder_name' => self::HOLDER,
        ])->assertSessionHasNoErrors();

        $this->assertSame(self::NUMBER, $lecturer->fresh()->account_number);
        Mail::assertNothingSent();
        $this->assertSame(0, AuditEntry::where('action', 'user.bank_changed')->count());
    }

    public function test_changing_one_existing_value_still_notifies_even_when_another_was_empty(): void
    {
        Mail::fake();
        $lecturer = $this->lecturer(['account_holder_name' => null]);

        $lecturer->update(['account_number' => '5550001111', 'account_holder_name' => 'New Holder']);

        Mail::assertSent(BankDetailsChangedMail::class, 1);
        $this->assertEqualsCanonicalizing(
            ['account_number', 'account_holder_name'],
            AuditEntry::where('action', 'user.bank_changed')->sole()->meta['fields'],
        );
    }

    public function test_a_save_that_changes_no_bank_field_sends_nothing(): void
    {
        Mail::fake();
        $lecturer = $this->lecturer();

        $this->actingAs($lecturer)->patch(route('profile.bankDetails.update'), [
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri',
            'account_number' => self::NUMBER, 'account_holder_name' => self::HOLDER,
        ])->assertSessionHasNoErrors();

        $lecturer->update(['name' => 'Renamed']);

        Mail::assertNothingSent();
        $this->assertSame(0, AuditEntry::where('action', 'user.bank_changed')->count());
    }

    public function test_a_change_by_any_path_is_reported(): void
    {
        Mail::fake();
        $lecturer = $this->lecturer();

        $lecturer->update(['account_holder_name' => 'New Holder']);

        Mail::assertSent(BankDetailsChangedMail::class, 1);
        $this->assertSame(['account_holder_name'], AuditEntry::where('action', 'user.bank_changed')->sole()->meta['fields']);
    }

    // No query on encrypted columns

    public function test_no_code_filters_or_sorts_on_an_encrypted_column(): void
    {
        $pattern = '/(where|orWhere|whereIn|orderBy|orderByDesc|groupBy|having|search)[A-Za-z]*\(\s*[\'"][^\'"]*(account_number|account_holder_name)/i';

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $this->assertDoesNotMatchRegularExpression($pattern, file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }
}
