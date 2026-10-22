<?php

namespace Tests\Feature;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimStalledMail;
use App\Mail\StalledClaimsDigestMail;
use App\Models\AppSetting;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\ClaimReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClaimRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-20 09:00:00', 'Africa/Blantyre'));
        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'Science', 'email' => 'sci-office@mubas.test']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'email' => 'hod-cs@mubas.test', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'email' => 'hod-is@mubas.test', 'school_code' => 'SCI']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A claim whose current stage was entered $daysAgo days ago (Blantyre midday). */
    protected function claim(string $status, int $daysAgo, string $department = 'CS', ?User $lecturer = null): Claim
    {
        $this->seq++;
        $lecturer ??= User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $department, 'qualification' => 'Bachelors']);
        $entered = Carbon::now('Africa/Blantyre')->startOfDay()->subDays($daysAgo)->addHours(12);

        $claim = Claim::create(['lecturer_id' => $lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026', 'status' => 'draft']);
        Claim::whereKey($claim->id)->update([
            'status' => $status, 'reference' => sprintf('CLM-2026-10-%04d', $this->seq),
            'submitted_at' => $status === 'draft' ? null : $entered->copy()->subDays(30),
        ]);

        // The previous stages' approvals, the last of them dated when this stage began.
        $chain = ['hod_approved' => [ApprovalStage::Hod], 'dean_approved' => [ApprovalStage::Hod, ApprovalStage::Dean]][$status] ?? [];

        if ($status === 'submitted') {
            Claim::whereKey($claim->id)->update(['submitted_at' => $entered]);
        }

        foreach ($chain as $i => $stage) {
            $isLast = $i === array_key_last($chain);
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => User::factory()->create(['role' => UserRole::Hod])->id, 'stage' => $stage,
                'decision' => 'approved', 'decided_at' => $isLast ? $entered : $entered->copy()->subDays(10),
            ]);
        }

        return $claim->fresh();
    }

    protected function dean(): User
    {
        return User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI', 'email' => 'dean@mubas.test']);
    }

    protected function finance(string $email = 'finance@mubas.test'): User
    {
        return User::factory()->create(['role' => UserRole::Finance, 'email' => $email]);
    }

    protected function due(): array
    {
        return app(ClaimReminders::class)->due()->map(fn ($i) => $i['claim']->reference.':'.$i['days'])->sort()->values()->all();
    }

    public function test_a_claim_qualifies_at_exactly_n_days_and_not_at_n_minus_one(): void
    {
        $seven = $this->claim('submitted', 7);
        $this->claim('submitted', 6);

        $this->assertSame([$seven->reference.':7'], $this->due());

        AppSetting::set(AppSetting::REMIND_AFTER_DAYS, '3');
        $this->assertCount(2, $this->due());
    }

    public function test_the_count_is_in_blantyre_days_not_hours(): void
    {
        // Entered 23:50 Blantyre seven calendar days ago: only a little over six days of clock time, but seven days by date.
        $claim = $this->claim('submitted', 7);
        Claim::whereKey($claim->id)->update(['submitted_at' => Carbon::now('Africa/Blantyre')->startOfDay()->subDays(7)->addHours(23)->addMinutes(50)->utc()]);

        $this->assertSame([$claim->reference.':7'], $this->due());
    }

    public function test_entering_a_new_stage_resets_the_count(): void
    {
        // Submitted long ago, but the HOD only approved 3 days ago: the Dean stage has waited 3 days.
        $recent = $this->claim('hod_approved', 3);
        $old = $this->claim('hod_approved', 8);

        $this->assertSame([$old->reference.':8'], $this->due());
        $this->assertNotContains($recent->reference.':3', $this->due());
    }

    public function test_drafts_rejected_and_paid_claims_are_ignored(): void
    {
        $this->claim('draft', 30);
        $this->claim('rejected', 30);
        $this->claim('paid', 30);

        $this->assertSame([], $this->due());
    }

    public function test_approvers_get_one_digest_each_and_each_lecturer_one_mail_per_claim(): void
    {
        Mail::fake();
        $dean = $this->dean();
        $financeA = $this->finance('fin-a@mubas.test');
        $financeB = $this->finance('fin-b@mubas.test');

        $hod1 = $this->claim('submitted', 8);
        $hod2 = $this->claim('submitted', 9);
        $hodOther = $this->claim('submitted', 10, 'IS');
        $deanClaim = $this->claim('hod_approved', 8);
        $financeClaim = $this->claim('dean_approved', 8);

        $this->artisan('claims:remind')->assertSuccessful();

        // HOD CS: one digest listing both claims; HOD IS: its own.
        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->hasTo('hod-cs@mubas.test') && $m->items->pluck('claim.reference')->sort()->values()->all() === collect([$hod1, $hod2])->pluck('reference')->sort()->values()->all());
        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->hasTo('hod-is@mubas.test') && $m->items->count() === 1);
        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->hasTo('dean@mubas.test') && $m->items->count() === 1 && $m->stage === ApprovalStage::Dean);
        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->hasTo('fin-a@mubas.test') && $m->stage === ApprovalStage::Finance);
        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->hasTo('fin-b@mubas.test') && $m->stage === ApprovalStage::Finance);
        Mail::assertSent(StalledClaimsDigestMail::class, 5);

        // One short mail per claim to its own lecturer, naming stage and days.
        Mail::assertSent(ClaimStalledMail::class, 5);
        Mail::assertSent(ClaimStalledMail::class, fn ($m) => $m->hasTo($deanClaim->lecturer->email) && $m->stage === ApprovalStage::Dean && $m->days === 8);
        Mail::assertSent(ClaimStalledMail::class, fn ($m) => $m->hasTo($hodOther->lecturer->email) && $m->stage === ApprovalStage::Hod && $m->days === 10);

        $this->assertSame(5, AuditEntry::where('action', 'claim.reminded')->count());
    }

    public function test_no_second_reminder_inside_n_days_and_again_after_n(): void
    {
        Mail::fake();
        $claim = $this->claim('submitted', 7);

        $this->artisan('claims:remind')->assertSuccessful();
        Mail::assertSent(ClaimStalledMail::class, 1);

        // The same day, run again: nothing.
        $this->artisan('claims:remind')->assertSuccessful();
        Mail::assertSent(ClaimStalledMail::class, 1);

        // Six days later: still inside N days.
        Carbon::setTestNow(Carbon::now()->addDays(6));
        $this->artisan('claims:remind')->assertSuccessful();
        Mail::assertSent(ClaimStalledMail::class, 1);

        // Seven days after the reminder: again, and once only.
        Carbon::setTestNow(Carbon::now()->addDay());
        $this->artisan('claims:remind')->assertSuccessful();
        $this->artisan('claims:remind')->assertSuccessful();
        Mail::assertSent(ClaimStalledMail::class, 2);
        $this->assertSame(2, AuditEntry::where('action', 'claim.reminded')->where('subject_id', $claim->id)->count());
    }

    public function test_a_reminder_from_an_earlier_stage_does_not_hold_back_the_next(): void
    {
        Mail::fake();
        $claim = $this->claim('submitted', 7);
        $this->artisan('claims:remind')->assertSuccessful();

        // The HOD approves the next day; the Dean stage starts counting from then.
        Carbon::setTestNow(Carbon::now()->addDay());
        Claim::whereKey($claim->id)->update(['status' => 'hod_approved']);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => User::factory()->create(['role' => UserRole::Hod])->id, 'stage' => ApprovalStage::Hod, 'decision' => 'approved', 'decided_at' => now()]);
        $this->dean();

        Carbon::setTestNow(Carbon::now()->addDays(7));
        $this->artisan('claims:remind')->assertSuccessful();

        Mail::assertSent(StalledClaimsDigestMail::class, fn ($m) => $m->stage === ApprovalStage::Dean);
    }

    public function test_a_dry_run_lists_what_it_would_send_and_sends_nothing(): void
    {
        Mail::fake();
        $claim = $this->claim('submitted', 9);

        $this->artisan('claims:remind --dry-run')
            ->expectsOutputToContain('Would send digest to hod-cs@mubas.test')
            ->expectsOutputToContain($claim->reference)
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, AuditEntry::where('action', 'claim.reminded')->count());
    }

    public function test_an_unresolvable_recipient_is_skipped_but_the_lecturer_is_still_told(): void
    {
        Mail::fake();
        Department::where('code', 'CS')->update(['email' => null]);
        $this->claim('submitted', 8);

        $this->artisan('claims:remind')->assertSuccessful();

        Mail::assertNotSent(StalledClaimsDigestMail::class);
        Mail::assertSent(ClaimStalledMail::class, 1);
    }

    public function test_a_failed_send_is_logged_and_neither_throws_nor_stops_the_others(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $event) {
            if (collect($event->message->getTo())->contains(fn ($a) => $a->getAddress() === 'hod-cs@mubas.test')) {
                throw new \RuntimeException('SMTP down');
            }
        });

        $failing = $this->claim('submitted', 8, 'CS');
        $other = $this->claim('submitted', 8, 'IS');
        $transport = app('mail.manager')->mailer()->getSymfonyTransport();

        $this->artisan('claims:remind')->assertSuccessful();

        $recipients = collect($transport->messages())->flatMap(fn ($m) => collect($m->getEnvelope()->getRecipients())->map(fn ($r) => $r->getAddress()));
        $this->assertFalse($recipients->contains('hod-cs@mubas.test'));
        $this->assertTrue($recipients->contains('hod-is@mubas.test'));
        $this->assertTrue($recipients->contains($other->lecturer->email));
        // The lecturer of the failed digest was still reminded, so that claim is recorded too.
        $this->assertTrue($recipients->contains($failing->lecturer->email));
        $this->assertSame(2, AuditEntry::where('action', 'claim.reminded')->count());
    }

    public function test_a_claim_whose_every_email_failed_is_tried_again_next_run(): void
    {
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('SMTP down'));
        $claim = $this->claim('submitted', 8);

        $this->artisan('claims:remind')->assertSuccessful();

        $this->assertSame(0, AuditEntry::where('action', 'claim.reminded')->count());
        $this->assertSame([$claim->reference.':8'], $this->due());
    }

    public function test_the_admin_setting_is_validated_saved_and_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertSame(7, AppSetting::remindAfterDays());

        $this->actingAs($admin)->patch(route('admin.rates.remindAfter.update'), ['remind_after_days' => 0])->assertSessionHasErrors('remind_after_days');
        $this->actingAs($admin)->patch(route('admin.rates.remindAfter.update'), ['remind_after_days' => 'x'])->assertSessionHasErrors('remind_after_days');
        $this->assertSame(7, AppSetting::remindAfterDays());

        $this->actingAs($admin)->patch(route('admin.rates.remindAfter.update'), ['remind_after_days' => 3])->assertRedirect(route('admin.rates.index'));

        $this->assertSame(3, AppSetting::remindAfterDays());
        $entry = AuditEntry::where('action', 'settings.remind_after_days')->firstOrFail();
        $this->assertSame([7, 3], [$entry->meta['old'], $entry->meta['new']]);
        $this->actingAs($admin)->get(route('admin.rates.index'))->assertOk()->assertSee('Remind after (days)')->assertSee('value="3"', false);

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);
        $this->actingAs($lecturer)->patch(route('admin.rates.remindAfter.update'), ['remind_after_days' => 5])->assertForbidden();
    }
}
