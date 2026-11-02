<?php

namespace Tests\Feature;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimSession;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\Module;
use App\Models\NonTeachingPeriod;
use App\Models\School;
use App\Models\Semester;
use App\Models\User;
use App\Services\ClaimOverlapGuard;
use App\Services\ClaimSemesters;
use App\Services\ClaimTotalCalculator;
use App\Services\ReportBuilder;
use App\Services\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * claims:seed-demo, on a throwaway SQLite database. "Now" is 2 Nov 2026, noon in Blantyre.
 */
class SeedDemoClaimsTest extends TestCase
{
    use RefreshDatabase;

    protected const TZ = 'Africa/Blantyre';

    /** @var array<int, string> */
    protected array $sostCodes = ['CSIS', 'MATH', 'PHYS', 'BIO'];

    protected User $dean;

    protected User $finance;

    protected User $csisHod;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-02 12:00:00', self::TZ));

        School::create(['id' => 1, 'code' => 'SOST', 'name' => 'School of Science and Technology']);
        School::create(['id' => 2, 'code' => 'SOE', 'name' => 'School of Engineering']);

        foreach ($this->sostCodes as $i => $code) {
            Department::create(['id' => $i + 1, 'code' => $code, 'name' => "Department {$code}", 'school_code' => 'SOST']);
        }

        Department::create(['id' => 9, 'code' => 'CIV', 'name' => 'Civil Engineering', 'school_code' => 'SOE']);

        Semester::create(['external_id' => 101, 'name' => 'Semester 1, 2025/2026', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'semester_number' => 1]);
        Semester::create(['external_id' => 102, 'name' => 'Semester 2, 2025/2026', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'semester_number' => 2]);

        $admin = User::factory()->admin()->create();

        foreach (['PhD' => 24000, 'Masters' => 17000, 'Bachelors' => 8000] as $qualification => $rate) {
            HourlyRate::create(['qualification' => $qualification, 'rate_per_hour' => $rate, 'effective_from' => '2026-08-03', 'created_by' => $admin->id]);
        }

        // People that already exist: the Executive Dean, Finance, and the HOD of CSIS and MATH only.
        $this->dean = User::factory()->dean()->create(['name' => 'Executive Dean SOST', 'school_code' => 'SOST', 'email' => 'dean@mubas.test']);
        $this->finance = User::factory()->finance()->create(['name' => 'Finance Officer', 'email' => 'finance@mubas.test']);
        $this->csisHod = User::factory()->hod()->create(['name' => 'Dr CSIS', 'department_code' => 'CSIS', 'email' => 'hod-csis@mubas.test']);
        User::factory()->hod()->create(['name' => 'Dr MATH', 'department_code' => 'MATH', 'email' => 'hod-math@mubas.test']);
        User::factory()->hod()->create(['name' => 'Dr CIV', 'department_code' => 'CIV', 'email' => 'hod-civ@mubas.test']);

        Module::create(['id' => 1, 'code' => 'CSIS101', 'name' => 'Programming', 'department_code' => 'CSIS', 'department_id' => 1]);
        Module::create(['id' => 2, 'code' => 'CSIS202', 'name' => 'Databases', 'department_code' => 'CSIS', 'department_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function seedDemo(array $options = []): string
    {
        $code = Artisan::call('claims:seed-demo', $options);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        return $output;
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    protected function demoLecturers()
    {
        return User::query()->where('role', UserRole::Lecturer)->where('email', 'like', '%@demo.test')->orderBy('id')->get();
    }

    protected function demoClaims()
    {
        return Claim::query()->whereIn('lecturer_id', $this->demoLecturers()->modelKeys())->with(['approvals', 'sessions', 'lecturer'])->orderBy('id')->get();
    }

    protected function day($value): string
    {
        return Carbon::parse($value)->setTimezone(self::TZ)->toDateString();
    }

    protected function daysBetween($from, $to): int
    {
        return (int) round((Carbon::parse($this->day($to))->getTimestamp() - Carbon::parse($this->day($from))->getTimestamp()) / 86400);
    }

    // People

    public function test_it_creates_lecturers_and_only_the_approvers_that_are_missing(): void
    {
        $this->seedDemo();

        $lecturers = $this->demoLecturers();
        $this->assertCount(12, $lecturers);
        $this->assertSame(range(1, 12), $lecturers->map(fn ($u) => (int) preg_replace('/^pt(\d+)\..*$/', '$1', $u->email))->sort()->values()->all());
        $this->assertSame(['PT1', 'PT2', 'PT3'], $lecturers->take(3)->pluck('name')->all());

        foreach ($lecturers as $lecturer) {
            $this->assertTrue(Hash::check('password', $lecturer->password));
            $this->assertTrue($lecturer->hasBankDetails());
            $this->assertNull($lecturer->timetable_username);
            $raw = DB::table('users')->where('id', $lecturer->id)->first();
            $this->assertStringStartsWith('eyJ', $raw->account_number, 'the account number is stored encrypted');
            $this->assertNotSame($lecturer->account_number, $raw->account_number);
        }

        foreach ($this->sostCodes as $code) {
            $this->assertCount(3, $lecturers->where('department_code', $code));
        }

        // The existing HODs, Dean and Finance are reused; a HOD is created only where one is missing.
        $this->assertSame(1, User::query()->where('role', UserRole::Hod)->where('department_code', 'CSIS')->count());
        $this->assertSame(1, User::query()->where('role', UserRole::Hod)->where('department_code', 'MATH')->count());
        $this->assertSame(['hod.bio@demo.test', 'hod.phys@demo.test'], User::query()->where('role', UserRole::Hod)->where('email', 'like', '%@demo.test')->orderBy('email')->pluck('email')->all());
        $this->assertSame('HOD PHYS', User::where('email', 'hod.phys@demo.test')->value('name'));
        $this->assertSame(1, User::query()->where('role', UserRole::Dean)->where('school_code', 'SOST')->count());
        $this->assertSame(1, User::query()->where('role', UserRole::Finance)->count());
        $this->assertSame(0, User::query()->where('role', UserRole::Lecturer)->where('department_code', 'CIV')->count());

        // Every claim was decided by the department's own HOD, the Dean and Finance.
        $this->assertTrue(ClaimApproval::query()->where('stage', ApprovalStage::Hod)->whereNotNull('approver_id')->get()->every(
            fn ($a) => $a->approver->department_code === $a->claim->lecturer->department_code
        ));
        $this->assertSame([$this->dean->id], ClaimApproval::query()->where('stage', ApprovalStage::Dean)->whereNotNull('approver_id')->pluck('approver_id')->unique()->values()->all());
        $this->assertSame([$this->finance->id], ClaimApproval::query()->where('stage', ApprovalStage::Finance)->whereNotNull('approver_id')->pluck('approver_id')->unique()->values()->all());
    }

    public function test_a_missing_dean_and_finance_user_are_created_once(): void
    {
        $this->dean->delete();
        $this->finance->delete();

        $this->seedDemo();

        $this->assertSame(1, User::where('email', 'dean.sost@demo.test')->count());
        $this->assertSame('Executive Dean', User::where('email', 'dean.sost@demo.test')->value('name'));
        $this->assertSame('Finance Director', User::where('email', 'finance@demo.test')->value('name'));
        $this->assertGreaterThan(0, ClaimApproval::where('stage', ApprovalStage::Finance)->whereNotNull('payment_reference')->count());
    }

    // Claims

    public function test_every_sost_department_has_claims_in_both_semesters_with_paid_ones(): void
    {
        $this->seedDemo();

        $semesters = app(ClaimSemesters::class);

        foreach ($this->sostCodes as $code) {
            $query = fn () => Claim::query()->whereHas('lecturer', fn ($q) => $q->where('department_code', $code)->where('email', 'like', '%@demo.test'));
            $count = $query()->count();
            $this->assertGreaterThanOrEqual(12, $count, "{$code} has too few claims");
            $this->assertLessThanOrEqual(20, $count, "{$code} has too many claims");

            $groups = $semesters->withClaims($query());
            $labels = $groups->pluck('label')->all();
            $this->assertContains('Semester 1 (2025/2026)', $labels, "{$code} has no Semester 1 claims");
            $this->assertContains('Semester 2 (2025/2026)', $labels, "{$code} has no Semester 2 claims");

            foreach ($groups as $group) {
                $paid = Claim::query()->whereIn('id', $group['claim_ids'])->where('status', ClaimStatus::Paid)->count();
                $this->assertGreaterThan(0, $paid, "{$code} has no paid claims in {$group['label']}");
            }
        }

        // Nothing for a department outside the school.
        $this->assertSame(0, Claim::whereHas('lecturer', fn ($q) => $q->where('department_code', 'CIV'))->count());
    }

    public function test_the_story_is_as_specified(): void
    {
        $this->seedDemo();

        $claims = $this->demoClaims();
        $now = Carbon::now();
        $this->assertGreaterThanOrEqual(48, $claims->count());

        // Reference and payment reference formats, and uniqueness.
        $this->assertSame($claims->count(), $claims->pluck('reference')->unique()->count());

        foreach ($claims as $claim) {
            $this->assertMatchesRegularExpression('/^CLM-2026-\d{2}-\d{4}$/', $claim->reference);
            $this->assertNotSame(ClaimStatus::Draft, $claim->status);
        }

        $approvals = ClaimApproval::query()->whereIn('claim_id', $claims->modelKeys())->get();
        $references = $approvals->whereNotNull('reference')->pluck('reference');
        $this->assertSame($references->count(), $references->unique()->count());
        $this->assertTrue($references->every(fn ($r) => preg_match('/^APR-2026-\d{2}-\d{4}$/', $r) === 1));
        $payments = $approvals->whereNotNull('payment_reference')->pluck('payment_reference');
        $this->assertSame($payments->count(), $payments->unique()->count());
        $this->assertSame($claims->where('status', ClaimStatus::Paid)->count(), $payments->count());

        // No decision before the previous step, nothing in the future, paid_at is the Finance decision.
        foreach ($claims as $claim) {
            $this->assertLessThanOrEqual($now->getTimestamp(), $claim->submitted_at->getTimestamp());
            $decided = $claim->approvals->whereNotNull('decision')->sortBy(['decided_at', 'id']);

            foreach ($decided as $approval) {
                $this->assertLessThanOrEqual($now->getTimestamp(), $approval->decided_at->getTimestamp());

                if ($approval->stage === ApprovalStage::Hod) {
                    continue;
                }

                $previous = $approval->stage === ApprovalStage::Dean ? ApprovalStage::Hod : ApprovalStage::Dean;
                $before = $decided->first(fn ($a) => $a->stage === $previous && $a->decision === ApprovalDecision::Approved && $a->decided_at->lt($approval->decided_at));
                $this->assertNotNull($before, "claim {$claim->reference}: a {$approval->stage->value} decision came before the {$previous->value} approval");
            }

            if ($claim->status === ClaimStatus::Paid) {
                $finance = $decided->last();
                $this->assertSame(ApprovalStage::Finance, $finance->stage);
                $this->assertTrue($claim->paid_at->equalTo($finance->decided_at));
                $this->assertLessThanOrEqual($now->getTimestamp(), $claim->paid_at->getTimestamp());
                $this->assertGreaterThanOrEqual('2026-09-01', $this->day($claim->paid_at));
                $this->assertLessThanOrEqual('2026-11-02', $this->day($claim->paid_at));
            }
        }

        $paidDays = $claims->where('status', ClaimStatus::Paid)->map(fn ($c) => $this->day($c->paid_at));
        $this->assertTrue($paidDays->contains(fn ($d) => $d >= '2026-11-01'), 'payments should reach early November');
        $this->assertTrue($paidDays->contains(fn ($d) => $d < '2026-10-01'));

        // Stage timings (days from the latest submission): Dean slowest, outliers to 9.
        $stageDays = ['hod' => [], 'dean' => [], 'finance' => []];

        foreach ($claims as $claim) {
            $previous = $claim->submitted_at;

            foreach ($claim->approvals->whereNotNull('decision')->where('decided_at', '>=', $claim->submitted_at)->sortBy('decided_at') as $approval) {
                if ($approval->decision !== ApprovalDecision::Approved) {
                    continue;
                }

                $stageDays[$approval->stage->value][] = $this->daysBetween($previous, $approval->decided_at);
                $previous = $approval->decided_at;
            }
        }

        $average = fn (array $d) => array_sum($d) / count($d);
        $this->assertGreaterThanOrEqual(1, min($stageDays['hod']));
        $this->assertLessThanOrEqual(3, max($stageDays['hod']));
        $this->assertGreaterThanOrEqual(2, min($stageDays['finance']));
        $this->assertLessThanOrEqual(6, max($stageDays['finance']));
        $this->assertGreaterThanOrEqual(3, min($stageDays['dean']));
        $this->assertLessThanOrEqual(9, max($stageDays['dean']));
        $this->assertGreaterThanOrEqual(7, max($stageDays['dean']), 'the Dean stage should have its long waits');
        $this->assertGreaterThan($average($stageDays['finance']), $average($stageDays['dean']));
        $this->assertGreaterThan($average($stageDays['hod']), $average($stageDays['dean']));
        $this->assertGreaterThan($average($stageDays['hod']), $average($stageDays['finance']));

        // 8 to 12 percent were rejected at some point, two of them reopened and paid.
        $rejectedEver = $approvals->where('decision', ApprovalDecision::Rejected)->pluck('claim_id')->unique();
        $share = $rejectedEver->count() / $claims->count();
        $this->assertGreaterThanOrEqual(0.08, $share);
        $this->assertLessThanOrEqual(0.12, $share);
        $reopened = $claims->whereIn('id', $rejectedEver->all())->where('status', ClaimStatus::Paid);
        $this->assertCount(2, $reopened);
        $this->assertTrue($reopened->every(fn ($c) => $c->approvals->where('stage', ApprovalStage::Hod)->whereNull('decision')->isEmpty() && $c->approvals->where('stage', ApprovalStage::Hod)->count() === 2));
        $stillRejected = $claims->where('status', ClaimStatus::Rejected);
        $this->assertGreaterThanOrEqual(2, $stillRejected->count());
        $reasons = $approvals->where('decision', ApprovalDecision::Rejected)->pluck('comment');
        $this->assertTrue($reasons->every(fn ($r) => filled($r)));
        $this->assertGreaterThanOrEqual(3, $reasons->unique()->count(), 'rejection reasons should vary');

        // Most August and September claims are paid; October is the heaviest month.
        $early = $claims->filter(fn ($c) => in_array($c->period_label, ['August 2026', 'September 2026'], true));
        $this->assertGreaterThan($early->count() / 2, $early->where('status', ClaimStatus::Paid)->count());

        $hours = fn (string $label) => (float) $claims->where('period_label', $label)->sum('total_hours');
        $this->assertGreaterThan($hours('August 2026'), $hours('October 2026'));
        $this->assertGreaterThan($hours('September 2026'), $hours('October 2026'));

        $kind = function (string $type, string $label) use ($claims) {
            return $claims->where('period_label', $label)->flatMap->sessions->filter(fn ($s) => $s->activity_type->value === $type);
        };
        $this->assertGreaterThan($kind('marking', 'September 2026')->sum('script_count'), $kind('marking', 'October 2026')->sum('script_count'));
        $this->assertGreaterThan(0, $kind('invigilation', 'October 2026')->count());
        $this->assertSame(0, $kind('invigilation', 'August 2026')->count() + $kind('invigilation', 'September 2026')->count());
        $odel = fn (string $label) => $claims->where('period_label', $label)->flatMap->sessions->where('is_odel', true)->count();
        $this->assertGreaterThan($odel('September 2026'), $odel('October 2026'));

        // Teaching is the majority of the hours.
        $teaching = $claims->flatMap->sessions->where('source.value', 'timetable')->sum(fn ($s) => (float) $s->hours);
        $this->assertGreaterThan((float) $claims->sum('total_hours') / 2, $teaching);

        // Semester claims come after the semesters end; monthly ones respect the deadline day (15th).
        foreach ($claims as $claim) {
            $submitted = $this->day($claim->submitted_at);

            if ($claim->period_type === 'semester') {
                $this->assertGreaterThanOrEqual('2026-10-31', $submitted);
                $this->assertContains($claim->period_label, ['Semester 1 (2025/2026)', 'Semester 2 (2025/2026)']);

                continue;
            }

            $this->assertGreaterThanOrEqual($claim->period_end->copy()->subDays($claim->period_label === 'October 2026' ? 10 : -1)->toDateString(), $submitted);

            if ($claim->period_label !== 'October 2026') {
                $deadline = $claim->period_end->copy()->addDay()->addDays(14)->toDateString();
                $this->assertLessThanOrEqual($deadline, $submitted, "{$claim->reference} was submitted after the deadline day");
            }
        }

        $this->assertGreaterThan(0, $claims->where('period_type', 'semester')->count());
        $this->assertLessThan($claims->count() / 2, $claims->where('period_type', 'semester')->count());

        // The pipeline: every stage has a recent claim and one waiting more than 7 days (submitted before 26 Oct).
        $today = '2026-11-02';

        foreach ([[ClaimStatus::Submitted, ApprovalStage::Hod], [ClaimStatus::HodApproved, ApprovalStage::Dean], [ClaimStatus::DeanApproved, ApprovalStage::Finance]] as [$status, $stage]) {
            $waiting = $claims->where('status', $status);
            $ages = $waiting->map(function ($claim) use ($today) {
                $entered = $claim->approvals->whereNotNull('decision')->where('decision', ApprovalDecision::Approved)->max('decided_at') ?? $claim->submitted_at;

                return $this->daysBetween($entered, $today.' 12:00');
            });
            $this->assertGreaterThan(0, $waiting->count(), "nothing at {$stage->value}");
            $this->assertLessThanOrEqual(5, $ages->min(), "no recent claim at {$stage->value}");
            $old = $waiting->filter(fn ($c, $i) => $ages[$i] > 7);
            $this->assertGreaterThanOrEqual(1, $old->count(), "no claim waiting more than 7 days at {$stage->value}");
            $this->assertTrue($old->every(fn ($c) => $this->day($c->submitted_at) < '2026-10-26'));
        }
    }

    public function test_totals_and_snapshots_follow_the_rate_rules(): void
    {
        $this->seedDemo();

        $calculator = app(ClaimTotalCalculator::class);

        foreach ($this->demoClaims() as $claim) {
            $rate = HourlyRate::resolveFor($claim->lecturer->qualification, $claim->submitted_at);
            $this->assertSame((string) $rate->rate_per_hour, (string) $claim->rate_snapshot);
            $this->assertSame($claim->lecturer->qualification, $claim->qualification_snapshot);
            $this->assertSame(6, $claim->scripts_per_hour_snapshot);

            $totals = $calculator->forClaim($claim, $claim->rate_snapshot, $claim->scripts_per_hour_snapshot);
            $this->assertEqualsWithDelta($totals['total_hours'], (float) $claim->total_hours, 0.001);
            $this->assertEqualsWithDelta(round($totals['total_hours'] * (float) $claim->rate_snapshot, 2), (float) $claim->total_amount, 0.001);
            $this->assertGreaterThan(0, (float) $claim->total_amount);

            $this->assertSame($claim->lecturer->bank_name, $claim->bank_name_snapshot);
            $this->assertSame($claim->lecturer->account_number, $claim->account_number_snapshot);
            $this->assertNotNull($claim->account_holder_name_snapshot);
            $this->assertStringStartsWith('eyJ', DB::table('claims')->where('id', $claim->id)->value('account_number_snapshot'));
        }
    }

    public function test_sessions_are_confirmed_dated_in_the_period_and_never_overlap(): void
    {
        NonTeachingPeriod::create(['name' => 'Staff day', 'start_date' => '2026-09-16', 'end_date' => '2026-09-16']);

        $this->seedDemo();

        $claims = $this->demoClaims();
        $guard = app(ClaimOverlapGuard::class);

        foreach ($claims as $claim) {
            $submittedOn = $this->day($claim->submitted_at);
            $this->assertTrue($claim->sessions->isNotEmpty());

            foreach ($claim->sessions as $session) {
                $this->assertTrue($session->confirmed);

                if ($session->session_date === null) {
                    $this->assertSame('marking', $session->activity_type->value);

                    continue;
                }

                $date = $session->session_date->toDateString();
                $this->assertGreaterThanOrEqual($claim->period_start->toDateString(), $date);
                $this->assertLessThanOrEqual($claim->period_end->toDateString(), $date);
                $this->assertLessThanOrEqual($submittedOn, $date, 'a session is dated after the claim was submitted');
                $this->assertNotSame('2026-09-16', $date, 'a session was placed in a non-teaching period');

                if ($session->source->value === 'timetable') {
                    $this->assertFalse($session->session_date->isWeekend());
                    $this->assertContains((int) $session->semester_id, [101, 102]);
                }
            }
        }

        // No two live claims of a lecturer overlap, except a semester claim beside monthly claims.
        foreach ($this->demoLecturers() as $lecturer) {
            $live = $guard->blocking($lecturer)->get();
            $this->assertCount($live->count(), $live->unique('reference'));

            foreach ($live as $a) {
                foreach ($live->where('id', '>', $a->id) as $b) {
                    $overlap = $a->period_start->lte($b->period_end) && $b->period_start->lte($a->period_end);

                    if ($a->period_type === 'monthly' && $b->period_type === 'monthly') {
                        $this->assertFalse($overlap, "{$a->reference} and {$b->reference} overlap");
                    }

                    if ($a->period_type === 'semester' && $b->period_type === 'semester') {
                        $this->assertNotSame($a->period_label, $b->period_label);
                    }
                }
            }

            // The same session is never on two live claims, and a rejected claim is never archived.
            $rows = ClaimSession::query()->whereIn('claim_id', $live->modelKeys())->where('source', 'timetable')->get();
            $keys = $rows->map(fn ($s) => $s->session_date->toDateString().'|'.$s->module_code.'|'.$s->class_code.'|'.$s->time);
            $this->assertSame($keys->count(), $keys->unique()->count(), "{$lecturer->name} has a session on two claims");

            // One lecturer is never in two places at the same time.
            $slots = $rows->map(fn ($s) => $s->session_date->toDateString().'|'.$s->time);
            $this->assertSame($slots->count(), $slots->unique()->count(), "{$lecturer->name} is double booked");
        }

        $this->assertSame(0, $claims->whereNotNull('archived_at')->count());
        $this->assertSame(0, AuditEntry::where('action', 'like', 'claim.%')->count());
    }

    public function test_reports_reconcile_across_roles(): void
    {
        $this->seedDemo();

        $claims = $this->demoClaims();
        $builder = app(ReportBuilder::class);
        $filters = new ReportFilters;

        $counted = $claims->where('status', '!=', ClaimStatus::Rejected);
        $paid = $claims->where('status', ClaimStatus::Paid);

        $dean = $builder->build($this->dean, $filters)->body;
        $this->assertSame($claims->count(), $dean['totals']['claims']);
        $this->assertEqualsWithDelta((float) $counted->sum('total_amount'), $dean['totals']['amount'], 0.01);

        // The HODs add up to the Dean's school total.
        $hodClaims = 0;
        $hodAmount = 0.0;

        foreach ($this->sostCodes as $code) {
            $hod = User::where('role', UserRole::Hod)->where('department_code', $code)->first();
            $body = $builder->build($hod, $filters)->body;
            $hodClaims += $body['totals']['claims'];
            $hodAmount += $body['totals']['amount'];
        }

        $this->assertSame($dean['totals']['claims'], $hodClaims);
        $this->assertEqualsWithDelta($dean['totals']['amount'], $hodAmount, 0.01);

        $finance = $builder->build($this->finance, $filters)->body;
        $this->assertSame($paid->count(), $finance['paid_count']);
        $this->assertEqualsWithDelta((float) $paid->sum('total_amount'), $finance['paid_amount'], 0.01);
        $this->assertEqualsWithDelta($finance['paid_amount'], (float) $finance['paid_by_month']->sum('amount'), 0.01);
        $this->assertSame($claims->where('status', ClaimStatus::DeanApproved)->count(), $finance['backlog_count']);
        $this->assertEqualsWithDelta((float) $claims->where('status', ClaimStatus::DeanApproved)->sum('total_amount'), $finance['backlog_amount'], 0.01);

        // The Finance backlog has claims in every age band.
        foreach (ReportBuilder::BACKLOG_BUCKETS as $bucket) {
            $this->assertGreaterThan(0, $finance['buckets'][$bucket]['count'], "no backlog claim in {$bucket}");
        }

    }

    // Safety

    public function test_it_sends_no_mail_and_calls_no_api(): void
    {
        Mail::fake();
        Http::fake();

        $this->seedDemo();

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Http::assertNothingSent();
    }

    public function test_existing_users_and_claims_are_untouched_and_a_second_run_changes_nothing(): void
    {
        $real = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS', 'qualification' => 'Masters', 'name' => 'Real Lecturer']);
        $claim = Claim::create(['lecturer_id' => $real->id, 'period_type' => 'monthly', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026', 'status' => 'draft']);

        $usersBefore = User::query()->orderBy('id')->get()->map->getAttributes()->all();
        $claimsBefore = Claim::query()->orderBy('id')->get()->map->getAttributes()->all();

        $this->seedDemo();

        $this->assertSame($usersBefore, User::query()->whereIn('id', array_column($usersBefore, 'id'))->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($claimsBefore, Claim::query()->whereIn('id', array_column($claimsBefore, 'id'))->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame('draft', $claim->fresh()->status->value);
        $this->assertSame(0, $real->claims()->where('id', '!=', $claim->id)->count());

        $counts = fn () => [User::count(), Claim::count(), ClaimApproval::count(), ClaimSession::count(), AuditEntry::count()];
        $after = $counts();

        $output = $this->seedDemo();

        $this->assertSame($after, $counts());
        $this->assertStringContainsString('already has demo claims', $output);
    }

    public function test_dry_run_writes_nothing_and_is_repeatable(): void
    {
        $counts = fn () => [User::count(), Claim::count(), ClaimApproval::count(), ClaimSession::count(), AuditEntry::count()];
        $before = $counts();

        $first = $this->seedDemo(['--dry-run' => true]);
        $second = $this->seedDemo(['--dry-run' => true]);

        $this->assertSame($before, $counts());
        $this->assertSame($first, $second, 'the fixed seed should give the same plan every time');
        $this->assertStringContainsString('DRY RUN', $first);
        $this->assertStringContainsString('Claims per department and status', $first);
        $this->assertStringContainsString('Totals by claim period', $first);
        $this->assertStringContainsString('HOD PHYS', $first);
        $this->assertStringContainsString('Finance backlog', $first);

        // And the real run builds what the dry run described.
        $real = $this->seedDemo();

        // DEMO_REPORT_FILE=path saves the real run's report, for reviewing the numbers by hand.
        if ($path = getenv('DEMO_REPORT_FILE')) {
            file_put_contents($path, $real);
        }

        $this->assertSame($this->summaryTable($first, 'Totals by claim period'), $this->summaryTable($real, 'Totals by claim period'));
        $this->assertSame($this->summaryTable($first, 'Claims per department and status'), $this->summaryTable($real, 'Claims per department and status'));
    }

    /** The table that follows a heading line, as plain text. */
    protected function summaryTable(string $output, string $heading): string
    {
        $start = strpos($output, $heading);
        $this->assertNotFalse($start, "missing {$heading}");
        $rest = substr($output, $start + strlen($heading));
        $end = strpos($rest, "\n\n");

        return trim($end === false ? $rest : substr($rest, 0, $end));
    }

    public function test_it_refuses_in_production_without_force(): void
    {
        $this->app['env'] = 'production';

        $this->assertSame(1, Artisan::call('claims:seed-demo'));
        $this->assertSame(0, User::where('email', 'like', '%@demo.test')->count());
        $this->assertSame(1, Artisan::call('claims:seed-demo', ['--remove' => true]));

        $this->assertSame(0, Artisan::call('claims:seed-demo', ['--force' => true]));
        $this->assertGreaterThan(0, Claim::count());
    }

    public function test_remove_deletes_only_what_it_created(): void
    {
        $real = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS', 'qualification' => 'Masters']);
        Claim::create(['lecturer_id' => $real->id, 'period_type' => 'monthly', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026', 'status' => 'draft']);
        $usersBefore = User::query()->orderBy('id')->get()->map->getAttributes()->all();
        $claimsBefore = Claim::query()->orderBy('id')->get()->map->getAttributes()->all();
        $auditBefore = AuditEntry::count();

        $this->seedDemo();
        $this->assertGreaterThan(0, Claim::count() - 1);
        $this->assertGreaterThan($auditBefore, AuditEntry::count());

        $dry = $this->seedDemo(['--remove' => true, '--dry-run' => true]);
        $this->assertStringContainsString('Would remove', $dry);
        $this->assertGreaterThan(1, Claim::count());

        $this->seedDemo(['--remove' => true]);

        $this->assertSame(0, User::where('email', 'like', '%@demo.test')->count());
        $this->assertSame($usersBefore, User::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($claimsBefore, Claim::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame(0, ClaimApproval::count());
        $this->assertSame(0, ClaimSession::count());
        $this->assertSame($auditBefore, AuditEntry::count());
        $this->assertSame(0, DB::table('claim_views')->count());

        // Semesters and rates were never touched, and it can be seeded again afterwards.
        $this->assertSame(2, Semester::count());
        $this->assertSame(3, HourlyRate::count());
        $this->seedDemo();
        $this->assertCount(12, $this->demoLecturers());
        $this->seedDemo(['--remove' => true]);
        $this->assertSame(0, User::where('email', 'like', '%@demo.test')->count());
    }

    public function test_remove_keeps_a_created_approver_that_decided_a_real_claim(): void
    {
        $this->seedDemo();

        $hod = User::where('email', 'hod.phys@demo.test')->first();
        $real = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'PHYS']);
        $claim = Claim::create(['lecturer_id' => $real->id, 'period_type' => 'monthly', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026', 'status' => 'submitted']);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod, 'decision' => ApprovalDecision::Approved, 'decided_at' => now()]);

        $this->seedDemo(['--remove' => true]);

        $this->assertNotNull(User::where('email', 'hod.phys@demo.test')->first());
        $this->assertSame(1, ClaimApproval::count());
        $this->assertSame(1, Claim::count());
    }

    public function test_it_never_creates_semesters_or_rates_and_stops_when_one_is_missing(): void
    {
        Semester::where('external_id', 102)->delete();

        $this->assertSame(1, Artisan::call('claims:seed-demo'));
        $this->assertStringContainsString('never creates semesters', Artisan::output());
        $this->assertSame(1, Semester::count());
        $this->assertSame(0, User::where('email', 'like', '%@demo.test')->count());
    }

    public function test_a_claim_that_cannot_get_a_rate_is_skipped_and_reported(): void
    {
        HourlyRate::query()->where('qualification', 'Bachelors')->delete();

        $output = $this->seedDemo();

        $this->assertStringContainsString('Claims skipped:', $output);
        $this->assertStringContainsString('no hourly rate applies to Bachelors', $output);
        $this->assertTrue($this->demoClaims()->every(fn ($c) => $c->lecturer->qualification->value !== 'Bachelors'));
        $this->assertGreaterThan(0, $this->demoClaims()->count());
        $this->assertSame(2, HourlyRate::count());
    }
}
