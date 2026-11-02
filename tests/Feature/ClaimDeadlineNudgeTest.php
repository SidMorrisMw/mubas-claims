<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Mail\ClaimDeadlineReminderMail;
use App\Models\AppSetting;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDeadlineNudge;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClaimDeadlineNudgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 10 November: the nudge is about October. The deadline day defaults to 15.
        Carbon::setTestNow(Carbon::parse('2026-11-10 09:00:00', 'Africa/Blantyre'));
        Http::preventStrayRequests();

        Semester::create([
            'external_id' => 3, 'name' => 'Semester 1, 2026/2027',
            'start_date' => '2026-08-01', 'end_date' => '2026-12-15', 'status' => 'active', 'semester_number' => 1,
        ]);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma', 'department_code' => 'CS',
        ]);
    }

    protected function cacheSessions(): void
    {
        Cache::put('timetable:sessions:enkhoma', [[
            'day' => 'Monday', 'time' => '07:30 - 09:20', 'hours' => 2.0, 'module_code' => 'CS101', 'module_name' => 'Intro',
            'class_code' => 'BSE1', 'room' => 'R1', 'semester_id' => 3, 'semester_name' => 'Semester 1, 2026/2027', 'semester_short' => 'S1',
        ]], now()->addYear());
    }

    protected function claim(User $lecturer, string $type, string $start, string $end, ClaimStatus $status = ClaimStatus::Draft): Claim
    {
        return Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => $type, 'period_start' => $start, 'period_end' => $end,
            'period_label' => $type === 'semester' ? 'Semester 1 (2026/2027)' : 'October 2026', 'status' => $status,
        ]);
    }

    protected function goTo(string $date): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} 08:00:00", 'Africa/Blantyre'));
    }

    public function test_a_lecturer_with_unclaimed_sessions_last_month_is_eligible(): void
    {
        $this->cacheSessions();

        $this->assertTrue(app(ClaimDeadlineNudge::class)->isEligible($this->lecturer()));
    }

    public function test_no_sessions_means_not_eligible(): void
    {
        $this->assertFalse(app(ClaimDeadlineNudge::class)->isEligible($this->lecturer()));
    }

    public function test_a_live_monthly_claim_for_the_month_means_not_eligible(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        $this->claim($lecturer, 'monthly', '2026-10-01', '2026-10-31');

        $this->assertFalse(app(ClaimDeadlineNudge::class)->isEligible($lecturer));
    }

    public function test_a_semester_claim_covering_the_month_means_not_eligible(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        $this->claim($lecturer, 'semester', '2026-08-01', '2026-12-15');

        $this->assertFalse(app(ClaimDeadlineNudge::class)->isEligible($lecturer));
    }

    public function test_a_rejected_or_archived_claim_does_not_count(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        $this->claim($lecturer, 'monthly', '2026-10-01', '2026-10-31', ClaimStatus::Rejected);
        $archived = $this->claim($lecturer, 'monthly', '2026-10-01', '2026-10-31', ClaimStatus::Rejected);
        $archived->forceFill(['archived_at' => now()])->saveQuietly();

        $this->assertTrue(app(ClaimDeadlineNudge::class)->isEligible($lecturer));
    }

    public function test_inactive_unlinked_and_non_lecturers_are_not_eligible(): void
    {
        $this->cacheSessions();
        $nudge = app(ClaimDeadlineNudge::class);

        $this->assertFalse($nudge->isEligible($this->lecturer(['is_active' => false])));
        $this->assertFalse($nudge->isEligible($this->lecturer(['timetable_username' => null])));
        $this->assertFalse($nudge->isEligible(User::factory()->create(['role' => UserRole::Hod, 'timetable_username' => 'someone'])));
    }

    public function test_the_banner_shows_before_the_deadline_with_a_start_link(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();

        $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()
            ->assertSee('Your October 2026 claim is not submitted yet. Submit it by 15 November 2026 so your Head of Department can pass it on.')
            ->assertSee('Start claim')
            ->assertSee('data-deadline-banner="due"', false)
            ->assertSee(e(route('lecturer.claims.sessions', ['period' => 'monthly|2026-10-01|2026-10-31|October 2026'])), false);
    }

    public function test_after_the_deadline_the_banner_is_the_softer_late_variant(): void
    {
        $this->goTo('2026-11-20');
        $this->cacheSessions();

        $this->actingAs($this->lecturer())->get(route('lecturer.dashboard'))->assertOk()
            ->assertSee('data-deadline-banner="late"', false)
            ->assertSee('you can still submit it now')
            ->assertDontSee('Submit it by 15 November 2026');
    }

    public function test_the_banner_is_hidden_when_not_eligible(): void
    {
        $lecturer = $this->lecturer();

        $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()->assertDontSee('data-deadline-banner', false);

        $this->cacheSessions();
        $this->claim($lecturer, 'monthly', '2026-10-01', '2026-10-31');

        $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()->assertDontSee('data-deadline-banner', false);
    }

    public function test_the_banner_follows_the_configured_deadline_day(): void
    {
        $this->cacheSessions();
        AppSetting::set(AppSetting::CLAIM_DEADLINE_DAY, '20');

        $this->actingAs($this->lecturer())->get(route('lecturer.dashboard'))->assertSee('Submit it by 20 November 2026');
    }

    public function test_reminders_only_go_out_inside_their_windows(): void
    {
        $this->cacheSessions();
        $this->lecturer();
        Mail::fake();

        // Deadline 15 November: nothing before the 8th or after the 15th.
        foreach (['2026-11-01', '2026-11-07', '2026-11-16', '2026-11-30'] as $day) {
            $this->goTo($day);
            $this->artisan('claims:remind-deadline')->assertSuccessful();
        }
        Mail::assertNothingSent();
    }

    public function test_the_first_reminder_goes_out_anywhere_in_its_window_and_the_final_in_its_own(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        Mail::fake();

        // The first day of the first window was missed: the 10th still sends it.
        $this->goTo('2026-11-10');
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        Mail::assertSent(ClaimDeadlineReminderMail::class, fn ($m) => $m->hasTo($lecturer->email) && ! $m->final && $m->monthLabel === 'October 2026');

        // The 12th is the last day of that window; the 13th starts the final window.
        $this->goTo('2026-11-12');
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        Mail::assertSent(ClaimDeadlineReminderMail::class, 1);

        $this->goTo('2026-11-15');
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        Mail::assertSent(ClaimDeadlineReminderMail::class, fn ($m) => $m->final);
        Mail::assertSent(ClaimDeadlineReminderMail::class, 2);

        $this->goTo('2026-11-16');
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        Mail::assertSent(ClaimDeadlineReminderMail::class, 2);

        $logged = AuditEntry::where('action', 'claim.deadline_reminded')->get();
        $this->assertSame(['first', 'final'], $logged->pluck('meta.which')->all());
        $this->assertSame([$lecturer->id], $logged->pluck('subject_id')->unique()->values()->all());
        $this->assertSame('2026-10', $logged->first()->meta['period']);
    }

    public function test_window_edges_follow_the_deadline_day(): void
    {
        $nudge = app(ClaimDeadlineNudge::class);
        $day = fn (string $d) => Carbon::parse("{$d} 00:00:00");

        $this->assertNull($nudge->reminderDue($day('2026-11-07')));
        $this->assertSame('first', $nudge->reminderDue($day('2026-11-08')));
        $this->assertSame('first', $nudge->reminderDue($day('2026-11-12')));
        $this->assertSame('final', $nudge->reminderDue($day('2026-11-13')));
        $this->assertSame('final', $nudge->reminderDue($day('2026-11-15')));
        $this->assertNull($nudge->reminderDue($day('2026-11-16')));

        // A deadline of 3 has no first window (it would start before the 1st); the final one runs 1st to 3rd.
        AppSetting::set(AppSetting::CLAIM_DEADLINE_DAY, '3');
        $this->assertSame('final', $nudge->reminderDue($day('2026-11-01')));
        $this->assertSame('final', $nudge->reminderDue($day('2026-11-03')));
        $this->assertNull($nudge->reminderDue($day('2026-11-04')));

        // A deadline of 5: the first window is only the 1st and 2nd.
        AppSetting::set(AppSetting::CLAIM_DEADLINE_DAY, '5');
        $this->assertSame('first', $nudge->reminderDue($day('2026-11-01')));
        $this->assertSame('first', $nudge->reminderDue($day('2026-11-02')));
        $this->assertSame('final', $nudge->reminderDue($day('2026-11-03')));
    }

    public function test_the_same_reminder_is_never_sent_twice(): void
    {
        $this->cacheSessions();
        $this->lecturer();
        Mail::fake();
        $this->goTo('2026-11-08');

        $this->artisan('claims:remind-deadline')->assertSuccessful();
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        $this->goTo('2026-11-11');
        $this->artisan('claims:remind-deadline')->assertSuccessful();

        Mail::assertSent(ClaimDeadlineReminderMail::class, 1);
        $this->assertSame(1, AuditEntry::where('action', 'claim.deadline_reminded')->count());
    }

    public function test_no_reminder_goes_to_someone_who_has_claimed(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        $this->claim($lecturer, 'monthly', '2026-10-01', '2026-10-31');
        Mail::fake();
        $this->goTo('2026-11-08');

        $this->artisan('claims:remind-deadline')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_dry_run_sends_and_records_nothing(): void
    {
        $this->cacheSessions();
        $lecturer = $this->lecturer();
        Mail::fake();
        $this->goTo('2026-11-08');

        $this->artisan('claims:remind-deadline', ['--dry-run' => true])
            ->expectsOutputToContain("Would remind {$lecturer->email}")
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, AuditEntry::where('action', 'claim.deadline_reminded')->count());
    }

    public function test_a_mail_failure_is_logged_not_thrown_and_retried_on_the_next_run(): void
    {
        $this->cacheSessions();
        $this->lecturer();
        $this->goTo('2026-11-08');

        // A mailer that cannot connect: nothing is listening on this local port.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        $this->assertSame(0, AuditEntry::where('action', 'claim.deadline_reminded')->count());

        config(['mail.default' => 'array']);
        Mail::fake();
        $this->artisan('claims:remind-deadline')->assertSuccessful();
        $this->assertSame(1, AuditEntry::where('action', 'claim.deadline_reminded')->count());
    }

    public function test_the_command_is_scheduled_daily_at_eight_in_blantyre(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'claims:remind-deadline'));

        $this->assertNotNull($event);
        $this->assertSame('0 8 * * *', $event->expression);
        $this->assertSame('Africa/Blantyre', (string) $event->timezone);
    }

    public function test_admin_can_set_the_deadline_day_within_one_to_twenty_eight_and_it_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertSame(15, AppSetting::claimDeadlineDay());

        foreach (['0', '29', 'x', ''] as $bad) {
            $this->actingAs($admin)->patch(route('admin.rates.claimDeadlineDay.update'), ['claim_deadline_day' => $bad])->assertSessionHasErrors('claim_deadline_day');
        }
        $this->assertSame(15, AppSetting::claimDeadlineDay());

        $this->actingAs($admin)->patch(route('admin.rates.claimDeadlineDay.update'), ['claim_deadline_day' => 10])->assertRedirect(route('admin.rates.index'));

        $this->assertSame(10, AppSetting::claimDeadlineDay());
        $entry = AuditEntry::where('action', 'settings.claim_deadline_day')->firstOrFail();
        $this->assertSame(['old' => 15, 'new' => 10], $entry->meta);
        $this->actingAs($admin)->get(route('admin.rates.index'))->assertSee('name="claim_deadline_day"', false)->assertSee('name="remind_after_days"', false);
    }

    public function test_only_admins_can_change_the_deadline_day(): void
    {
        $this->actingAs($this->lecturer())->patch(route('admin.rates.claimDeadlineDay.update'), ['claim_deadline_day' => 5])->assertForbidden();

        $this->assertSame(15, AppSetting::claimDeadlineDay());
    }
}
