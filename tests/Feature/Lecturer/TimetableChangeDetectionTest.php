<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimSemesters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The false "timetable has changed" banner and the semester labels.
 *
 * The fixture is the live case: Introduction to Software Engineering
 * (semester 3, Semester 1 of 2026/2027) runs at the same time as Cloud
 * Computing (semester 2, Semester 2 of 2025/2026), both for class BSE1.
 */
class TimetableChangeDetectionTest extends TestCase
{
    use RefreshDatabase;

    protected const PERIOD = 'monthly|2026-08-01|2026-08-31|August 2026';

    protected const ISE = 'Introduction to Software Engineering';

    protected const CCS = 'Cloud Computing';

    protected User $lecturer;

    /** @var array<string, array<int, array<string, string>>> keyed by semester id */
    protected array $timetable = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-11-15 10:00:00');
        Cache::flush();

        HourlyRate::create(['qualification' => 'Bachelors', 'rate_per_hour' => 8000, 'effective_from' => '2025-01-01', 'created_by' => User::factory()->admin()->create()->id]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CIS-CCS-121', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma', 'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri', 'account_number' => '1234567890', 'account_holder_name' => 'Enock Nkhoma',
        ]);

        $this->timetable = [
            '2' => [
                $this->slot('Wednesday', '15:30 - 17:20', 'CIS-CCS-121', self::CCS, 'E225'),
                $this->slot('Thursday', '13:30 - 15:20', 'CIS-CCS-121', self::CCS, 'E224'),
            ],
            '3' => [
                $this->slot('Monday', '07:30 - 09:20', 'CIS-ISE-111', self::ISE, 'NT-4'),
                $this->slot('Tuesday', '07:30 - 09:20', 'CIS-ISE-111', self::ISE, 'NT-4'),
            ],
        ];

        Http::fake(function ($request) {
            if (preg_match('#class-timetable/BSE1/(\d+)$#', $request->url(), $m)) {
                return Http::response(['data' => $this->timetable[$m[1]] ?? []]);
            }

            return Http::response([], 404);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function slot(string $day, string $time, string $module, string $name, string $room): array
    {
        return ['lecturer' => 'enkhoma', 'day' => $day, 'time' => $time, 'module_code' => $module, 'name' => $name, 'room' => $room];
    }

    /** The semesters table as the portal lists it, or only the two rows the live site has. */
    protected function semesters(bool $all): void
    {
        $window = ['start_date' => '2026-08-02T22:00:00Z', 'end_date' => '2026-10-29T22:00:00Z', 'status' => 'active'];

        Semester::create(['external_id' => 1, 'name' => 'Semester , 2025/2026', 'semester_number' => 2, 'academic_year_id' => 1] + $window);
        Semester::create(['external_id' => 2, 'name' => 'Semester , 2025/2026', 'semester_number' => 2, 'academic_year_id' => 1] + $window);

        if ($all) {
            Semester::query()->where('external_id', 1)->update(['semester_number' => 1, 'start_date' => '2026-01-04T22:00:00Z', 'end_date' => '2026-05-30T22:00:00Z']);
            Semester::create(['external_id' => 3, 'name' => 'Semester , 2026/2027', 'semester_number' => 1, 'academic_year_id' => 2] + $window);
            Semester::create(['external_id' => 4, 'name' => 'Semester , 2026/2027', 'semester_number' => 1, 'academic_year_id' => 2] + $window);
            Semester::create(['external_id' => 5, 'name' => 'Semester , 2026/2027', 'semester_number' => 2, 'academic_year_id' => 2, 'start_date' => '2027-01-03T22:00:00Z', 'end_date' => '2027-05-29T22:00:00Z', 'status' => 'active']);
        }
    }

    protected function page()
    {
        return $this->actingAs($this->lecturer)->get(route('lecturer.claims.sessions', ['period' => self::PERIOD]));
    }

    protected function refresh(Claim $claim)
    {
        return $this->actingAs($this->lecturer)->post(route('lecturer.claims.refreshSessions', $claim));
    }

    protected function assertNoChangeNotice($response): void
    {
        $response->assertOk()
            ->assertDontSee('Your timetable has changed')
            ->assertDontSee('No longer on your timetable');
    }

    // The false positive

    public function test_an_unchanged_timetable_never_shows_the_banner_or_flags_even_when_a_semester_has_no_row(): void
    {
        // Only the two live rows: the semester of the ISE sessions has no row.
        $this->semesters(all: false);

        $first = $this->page();
        $this->assertNoChangeNotice($first);
        $first->assertSee(self::ISE)->assertSee(self::CCS);

        $claim = Claim::sole();
        $ise = $claim->sessions()->where('module_code', 'CIS-ISE-111')->count();
        $this->assertSame(9, $ise, 'every Monday and Tuesday of August is on the claim');

        // Loading again, and clicking Refresh any number of times, never raises it.
        foreach (range(1, 3) as $i) {
            $this->assertNoChangeNotice($this->page());
            $this->refresh($claim)->assertRedirect();
            $this->assertNoChangeNotice($this->page());
        }

        $this->assertSame($ise, $claim->sessions()->where('module_code', 'CIS-ISE-111')->count());
        $this->assertSame(0, $claim->sessions()->where('stale', true)->count());
    }

    public function test_a_claim_already_flagged_by_the_old_bug_clears_on_the_next_load(): void
    {
        $this->semesters(all: false);
        $this->assertNoChangeNotice($this->page());
        $claim = Claim::sole();

        // What the live claim looked like: the ISE rows persisted as stale.
        ClaimSession::where('claim_id', $claim->id)->where('module_code', 'CIS-ISE-111')->update(['stale' => true]);

        $this->assertNoChangeNotice($this->page());
        $this->refresh($claim);
        $this->assertSame(0, $claim->sessions()->where('stale', true)->count());
    }

    // Real changes

    public function test_an_added_session_is_detected_and_refresh_clears_it(): void
    {
        $this->semesters(all: true);
        $this->assertNoChangeNotice($this->page());
        $claim = Claim::sole();
        $before = $claim->sessions()->count();

        $this->timetable['3'][] = $this->slot('Friday', '10:30 - 12:20', 'CIS-ISE-111', self::ISE, 'NT-4');

        $this->page()->assertSee('Your timetable has changed')->assertDontSee('No longer on your timetable');

        $this->refresh($claim);
        $this->assertGreaterThan($before, $claim->sessions()->count());
        $this->assertNoChangeNotice($this->page());

        $count = $claim->sessions()->count();
        $this->refresh($claim);
        $this->assertSame($count, $claim->sessions()->count(), 'refresh is idempotent');
    }

    public function test_a_removed_session_is_flagged_and_kept_until_the_lecturer_drops_it(): void
    {
        $this->semesters(all: true);
        $this->page();
        $claim = Claim::sole();
        $confirmed = $claim->sessions()->where('confirmed', true)->count();

        // Tuesday ISE leaves the timetable.
        $this->timetable['3'] = [$this->slot('Monday', '07:30 - 09:20', 'CIS-ISE-111', self::ISE, 'NT-4')];

        $this->page()->assertSee('Your timetable has changed')->assertSee('No longer on your timetable');

        $this->refresh($claim);

        // The banner clears once refreshed; the gone sessions stay, flagged.
        $this->page()->assertDontSee('Your timetable has changed')->assertSee('No longer on your timetable');

        // Nothing is silently removed: the rows stay, flagged, still ticked.
        $this->assertSame($confirmed, $claim->sessions()->where('confirmed', true)->count());
        $gone = $claim->sessions()->where('stale', true)->get();
        $this->assertGreaterThan(0, $gone->count());
        $this->assertSame(['Tuesday'], $gone->pluck('day')->unique()->values()->all());
        $this->assertTrue($gone->every(fn ($s) => $s->confirmed));

        // The Monday sessions, still on the timetable, are never offered for removal.
        $monday = $claim->sessions()->where('day', 'Monday')->first();
        $this->actingAs($this->lecturer)->deleteJson(route('lecturer.claims.destroySession', [$claim, $monday]))->assertForbidden();
        $this->actingAs($this->lecturer)->deleteJson(route('lecturer.claims.destroySession', [$claim, $gone->first()]))->assertOk();
    }

    protected function assertMoveIsDetected(string $field, string $value, bool $oldRowsStayFlagged): void
    {
        $this->semesters(all: true);

        $this->assertNoChangeNotice($this->page());

        $this->timetable['3'][0][$field] = $value;
        $this->page()->assertSee('Your timetable has changed');

        $this->refresh(Claim::sole());

        // The banner clears after Refresh. A session that left its old slot
        // stays flagged for the lecturer to drop; one updated in place does not.
        $after = $this->page()->assertOk()->assertDontSee('Your timetable has changed');
        $oldRowsStayFlagged ? $after->assertSee('No longer on your timetable') : $after->assertDontSee('No longer on your timetable');
    }

    public function test_a_session_moved_in_time_is_detected(): void
    {
        $this->assertMoveIsDetected('time', '09:30 - 11:20', true);
    }

    public function test_a_session_moved_to_another_room_is_detected(): void
    {
        $this->assertMoveIsDetected('room', 'NT-9', false);
    }

    public function test_a_session_moved_to_another_day_is_detected(): void
    {
        $this->assertMoveIsDetected('day', 'Friday', true);
    }

    // Labels

    public function test_labels_come_from_each_sessions_own_semester_and_match_on_every_page(): void
    {
        $this->semesters(all: true);

        $claimPage = $this->page()->assertOk();
        $claimPage->assertSee('Semester 1 (2026/2027)')->assertSee('Semester 2 (2025/2026)');

        $dashboard = $this->actingAs($this->lecturer)->get(route('lecturer.dashboard'))->assertOk();
        $dashboard->assertSee('Semester 1 (2026/2027)')->assertSee('Semester 2 (2025/2026)');

        // One label per session, from its own reference: ISE is never the other one.
        $claim = Claim::sole();
        $labels = Semester::labelsFor($claim->sessions->pluck('semester_id'));
        $this->assertSame('Semester 1 (2026/2027)', $labels[(string) $claim->sessions->firstWhere('module_code', 'CIS-ISE-111')->semester_id]);
        $this->assertSame('Semester 2 (2025/2026)', $labels[(string) $claim->sessions->firstWhere('module_code', 'CIS-CCS-121')->semester_id]);

        foreach ([$claimPage, $dashboard] as $response) {
            $response->assertDontSee('Semester 3')->assertDontSee('Sem 3');
        }
    }

    public function test_a_duplicate_record_gives_the_same_label_and_no_duplicate_entry(): void
    {
        $this->semesters(all: true);
        // Record 4 is a duplicate of 3 and carries the same slots.
        TimetableLecturer::where('username', 'enkhoma')->update(['modules' => [
            ['module_code' => 'CIS-CCS-121', 'class_code' => 'BSE1', 'semester_id' => 2],
            ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 3],
            ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 4],
        ]]);
        $this->timetable['4'] = $this->timetable['3'];

        $this->assertSame(
            Semester::labelsFor([3])->get('3'),
            Semester::labelsFor([4])->get('4'),
        );

        $this->assertNoChangeNotice($this->page());
        $claim = Claim::sole();
        $this->assertSame(9, $claim->sessions()->where('module_code', 'CIS-ISE-111')->where('day', 'Monday')->count() + 4);

        // The picker lists the semester once.
        $picker = $this->actingAs($this->lecturer)->get(route('lecturer.claims.create'))->assertOk()->getContent();
        $this->assertLessThanOrEqual(1, substr_count($picker, 'Semester 1, 2026/2027'));
    }

    public function test_with_only_the_live_rows_the_ise_sessions_have_no_label(): void
    {
        $this->semesters(all: false);

        $page = $this->page();

        $page->assertSee('Semester 2 (2025/2026)');
        $page->assertDontSee('Semester 1 (2026/2027)')->assertDontSee('Semester 3')->assertDontSee('Sem 3');

        $dashboard = $this->actingAs($this->lecturer)->get(route('lecturer.dashboard'))->assertOk();
        $dashboard->assertSee(self::ISE)->assertDontSee('Semester 3')->assertDontSee('Sem 3');
    }

    public function test_a_label_recorded_with_the_session_is_kept_when_its_row_is_missing(): void
    {
        $this->semesters(all: false);
        $this->page();

        // As on the live claim: the label was recorded when the session was added.
        ClaimSession::where('module_code', 'CIS-ISE-111')->update(['semester_name' => 'Semester 1 (2026/2027)']);

        $this->page()->assertSee('Semester 1 (2026/2027)')->assertDontSee('Semester 3');
    }

    public function test_unknown_window_sessions_are_not_ticked_by_default(): void
    {
        $this->semesters(all: false);
        $this->page();

        $claim = Claim::sole();
        $this->assertTrue($claim->sessions()->where('module_code', 'CIS-CCS-121')->where('confirmed', true)->exists());
        $this->assertSame(0, $claim->sessions()->where('module_code', 'CIS-ISE-111')->where('confirmed', true)->count());
    }

    // Grouping

    public function test_a_claim_with_both_concurrent_semesters_groups_under_each(): void
    {
        $this->semesters(all: true);
        $this->page();

        $groups = app(ClaimSemesters::class)->withClaims(Claim::query()->where('claims.lecturer_id', $this->lecturer->id));

        $this->assertEqualsCanonicalizing(
            ['Semester 1 (2026/2027)', 'Semester 2 (2025/2026)'],
            $groups->pluck('label')->all(),
        );

        $claim = Claim::sole();
        foreach ($groups as $group) {
            $this->assertSame([$claim->id], $group['claim_ids']);
            $this->assertSame(1, $group['claims']);
        }
    }

    public function test_the_two_records_of_one_semester_are_one_group_and_unmapped_references_group_nothing(): void
    {
        $this->semesters(all: true);
        $claim = Claim::create(['lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'status' => 'draft']);

        foreach ([3, 4, 99] as $id) {
            $claim->sessions()->create(['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-08-03', 'day' => 'Monday', 'module_code' => 'M'.$id, 'class_code' => 'BSE1', 'time' => '07:30 - 09:20', 'semester_id' => $id, 'hours' => 2, 'confirmed' => true]);
        }

        $groups = app(ClaimSemesters::class)->withClaims(Claim::query()->where('claims.id', $claim->id));

        $this->assertSame(['Semester 1 (2026/2027)'], $groups->pluck('label')->all());
    }

    public function test_a_duties_only_claim_uses_its_date_only_when_one_semester_covers_it(): void
    {
        $this->semesters(all: true);
        // 1 Sep 2026 is covered by records 2, 3 and 4: two distinct labels.
        $both = Claim::create(['lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'status' => 'draft']);
        // 1 Feb 2026 is covered only by record 1.
        $one = Claim::create(['lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-02-01', 'period_end' => '2026-02-28', 'status' => 'draft']);

        $groups = app(ClaimSemesters::class)->withClaims(Claim::query()->whereIn('claims.id', [$both->id, $one->id]));

        $this->assertSame(['Semester 1 (2025/2026)'], $groups->pluck('label')->all());
        $this->assertSame([$one->id], $groups->first()['claim_ids']);
    }
}
