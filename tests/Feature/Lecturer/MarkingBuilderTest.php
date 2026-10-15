<?php

namespace Tests\Feature\Lecturer;

use App\Models\AppSetting;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Marking is a script count and an optional note. Its hours are the claim's
 * total scripts over scripts per hour, rounded once, and carry no module,
 * date or typed hours.
 */
class MarkingBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected Claim $claim;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-11-15 10:00:00');

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'status' => 'active']);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => User::factory()->admin()->create()->id,
        ]);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);

        $this->claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => 'draft',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function marking(int $scripts, array $overrides = []): array
    {
        static $n = 0;
        $n++;

        return $overrides + [
            'client_id' => 'm'.$n, 'id' => null, 'type' => 'marking', 'hours' => null,
            'description' => null, 'date' => null, 'script_count' => $scripts,
            'evidence_path' => null, 'evidence_filename' => null,
        ];
    }

    protected function autosave(array $duties)
    {
        return $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $this->claim), [
            'sessions' => [],
            'duties' => $duties,
        ]);
    }

    protected function builder()
    {
        return $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => $this->claim->periodKey()]));
    }

    public function test_three_entries_of_ten_scripts_give_five_hours_and_forty_thousand(): void
    {
        $this->autosave([$this->marking(10), $this->marking(10), $this->marking(10)])
            ->assertOk()
            ->assertJsonPath('total_hours', 5)
            ->assertJsonPath('total_amount', 40000);

        $claim = $this->claim->fresh();
        $this->assertSame('5.00', $claim->total_hours);
        $this->assertSame('40000.00', $claim->total_amount);
    }

    public function test_eight_scripts_give_one_hour(): void
    {
        $this->autosave([$this->marking(8)])->assertOk()->assertJsonPath('total_hours', 1);

        $this->assertSame('8000.00', $this->claim->fresh()->total_amount);
    }

    public function test_the_builder_shows_the_derived_hours_from_the_same_number(): void
    {
        $this->autosave([$this->marking(10), $this->marking(10), $this->marking(10)])->assertOk();

        $this->builder()
            ->assertOk()
            ->assertSee('30 scripts / 6 per hour = 5 hours')
            ->assertSee('var scriptsPerHour = 6;', false);
    }

    public function test_the_admin_setting_changes_the_figure(): void
    {
        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '10');

        $this->autosave([$this->marking(30)])->assertOk()->assertJsonPath('total_hours', 3);

        $this->builder()
            ->assertSee('30 scripts / 10 per hour = 3 hours')
            ->assertSee('var scriptsPerHour = 10;', false);
    }

    public function test_typed_hours_date_and_module_on_a_marking_row_are_ignored(): void
    {
        $this->autosave([$this->marking(6, ['hours' => 9, 'date' => '2026-11-05', 'description' => 'CS101 end of semester'])])->assertOk();

        $row = $this->claim->sessions()->sole();
        $this->assertSame('0.00', $row->hours);
        $this->assertNull($row->session_date);
        $this->assertNull($row->module_code);
        $this->assertSame('CS101 end of semester', $row->description);
        $this->assertSame('1.00', $this->claim->fresh()->total_hours);
    }

    public function test_the_builder_hides_hours_and_date_for_marking_and_asks_for_scripts(): void
    {
        $this->autosave([$this->marking(10)])->assertOk();

        $html = $this->builder()->assertOk()->getContent();

        // The server renders the marking row with hours and date hidden.
        $this->assertMatchesRegularExpression('/duty-hours-field space-y-1\.5 hidden/', $html);
        $this->assertMatchesRegularExpression('/duty-date-field space-y-1\.5 hidden/', $html);
        $this->assertStringContainsString('Enter the number of scripts marked', $html);
        $this->assertStringContainsString('Note (optional)', $html);
    }

    // Legacy drafts

    public function test_a_legacy_marking_row_with_typed_hours_and_no_scripts_is_flagged_and_not_counted(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'marking', 'hours' => 4,
            'description' => 'End of semester marking', 'confirmed' => true,
        ]);

        $this->builder()
            ->assertOk()
            ->assertSee('data-legacy-hours="1"', false)
            ->assertSee('Re-enter this marking as a number of scripts', false);

        $this->claim->recalculateTotals();
        $this->assertSame('0.00', $this->claim->fresh()->total_hours);
    }

    public function test_autosaving_a_legacy_row_without_scripts_keeps_its_typed_hours_until_scripts_replace_them(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'marking', 'hours' => 4,
            'description' => 'End of semester marking', 'confirmed' => true,
        ]);
        $id = $this->claim->sessions()->sole()->id;

        $this->autosave([$this->marking(0, ['id' => $id, 'script_count' => null, 'description' => 'End of semester marking'])])->assertOk();
        $this->assertSame('4.00', $this->claim->sessions()->sole()->hours);

        $this->autosave([$this->marking(12, ['id' => $id, 'description' => 'End of semester marking'])])->assertOk();

        $row = $this->claim->sessions()->sole();
        $this->assertSame('0.00', $row->hours);
        $this->assertSame(12, $row->script_count);
        $this->assertSame('2.00', $this->claim->fresh()->total_hours);
    }

    public function test_a_legacy_row_is_refused_at_submit_with_the_re_enter_message(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'marking', 'hours' => 4, 'confirmed' => true,
        ]);

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $this->claim))
            ->assertRedirect(route('lecturer.claims.summary', $this->claim))
            ->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'Re-enter this marking as a number of scripts'));

        $this->assertSame('draft', $this->claim->fresh()->status->value);
    }

    public function test_other_duty_types_still_count_their_typed_hours(): void
    {
        $this->autosave([
            $this->marking(12),
            [
                'client_id' => 'o1', 'id' => null, 'type' => 'consultation', 'hours' => 2.5,
                'description' => 'Consulting', 'date' => null, 'script_count' => null,
                'evidence_path' => null, 'evidence_filename' => null,
            ],
        ])->assertOk()->assertJsonPath('total_hours', 4.5);
    }

    public function test_the_header_asks_for_duties_when_there_are_no_timetable_sessions(): void
    {
        $this->builder()
            ->assertOk()
            ->assertSee('Add your marking, invigilation or other duties below.')
            ->assertDontSee('Confirm the sessions you actually taught.');
    }

    public function test_the_header_keeps_its_wording_when_sessions_exist(): void
    {
        $this->claim->sessions()->create([
            'source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-11-02', 'day' => 'Monday',
            'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2, 'confirmed' => true,
        ]);

        $this->builder()
            ->assertOk()
            ->assertSee('Confirm the sessions you actually taught.')
            ->assertDontSee('Add your marking, invigilation or other duties below.');
    }
}
