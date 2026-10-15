<?php

namespace Tests\Feature\Admin;

use App\Enums\Qualification;
use App\Models\AuditEntry;
use App\Models\NonTeachingPeriod;
use App\Models\Semester;
use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Audit log page and the entries the existing admin actions write.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    protected function entry(string $action, string $summary, ?User $actor = null, string $at = '2026-11-15 08:00:00'): AuditEntry
    {
        return AuditEntry::create([
            'actor_id' => ($actor ?? $this->admin)->id, 'action' => $action, 'summary' => $summary, 'created_at' => $at,
        ]);
    }

    protected function page(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.audit.index', $query))->assertOk();
    }

    // The service

    public function test_record_stores_actor_subject_and_meta_and_drops_secret_keys(): void
    {
        $this->actingAs($this->admin);
        $subject = User::factory()->create();

        app(AuditLog::class)->record('user.created', 'Invited someone', $subject, [
            'role' => 'hod', 'password' => 'hunter2', 'invite_token' => 'abc', 'account_number' => '123',
            'bank_name' => 'X', 'signature_path' => 'sig.png', 'nested' => ['secret' => 's', 'ok' => 1],
        ]);

        $entry = AuditEntry::firstOrFail();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame(User::class, $entry->subject_type);
        $this->assertSame($subject->id, $entry->subject_id);
        $this->assertSame(['role' => 'hod', 'nested' => ['ok' => 1]], $entry->meta);
    }

    // Wiring into the existing admin actions

    public function test_existing_admin_actions_still_work_and_each_writes_an_entry(): void
    {
        $this->actingAs($this->admin);
        $semester = Semester::create(['external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-01-31', 'status' => 'active']);

        $this->post(route('admin.rates.store'), [
            'qualification' => Qualification::Masters->value, 'rate_per_hour' => 9000, 'effective_from' => '2026-12-01',
        ])->assertRedirect(route('admin.rates.index'))->assertSessionHas('success', 'New rate added.');

        $this->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 8])
            ->assertRedirect(route('admin.rates.index'))->assertSessionHas('success', 'Scripts per hour updated.');

        $this->patch(route('admin.semesters.update', $semester), ['semester_number' => 2])
            ->assertRedirect(route('admin.semesters.index'));

        $this->post(route('admin.periods.store'), ['name' => 'Christmas', 'start_date' => '2026-12-25'])
            ->assertRedirect(route('admin.periods.index'));
        $period = NonTeachingPeriod::firstOrFail();

        $this->delete(route('admin.periods.destroy', $period))->assertRedirect(route('admin.periods.index'));

        $this->assertSame(2, $semester->fresh()->semester_number);
        $this->assertSame(0, NonTeachingPeriod::count());

        $this->assertEqualsCanonicalizing(
            ['rate.created', 'settings.scripts_per_hour', 'semester.updated', 'holiday.added', 'holiday.removed'],
            AuditEntry::pluck('action')->all(),
        );

        $rate = AuditEntry::where('action', 'rate.created')->first();
        $this->assertEquals(9000, $rate->meta['rate_per_hour']);

        $setting = AuditEntry::where('action', 'settings.scripts_per_hour')->first();
        $this->assertSame(6, $setting->meta['old']);
        $this->assertSame(8, $setting->meta['new']);
    }

    public function test_a_rejected_change_writes_nothing(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 0])
            ->assertSessionHasErrors('scripts_per_hour');

        $this->assertSame(0, AuditEntry::count());
    }

    public function test_the_old_admin_pages_still_render(): void
    {
        foreach (['admin.dashboard', 'admin.rates.index', 'admin.semesters.index', 'admin.periods.index'] as $name) {
            $this->actingAs($this->admin)->get(route($name))->assertOk()->assertSee('Audit log')->assertSee('Users');
        }
    }

    // The page

    public function test_newest_first_with_actor_summary_and_blantyre_time(): void
    {
        $this->entry('rate.created', 'Older change', null, '2026-11-14 08:00:00');
        $this->entry('user.deactivated', 'Newer change', null, '2026-11-15 08:00:00');

        $html = $this->page()->getContent();

        $this->assertLessThan(strpos($html, 'Older change'), strpos($html, 'Newer change'));
        $this->assertStringContainsString('By Ada Admin', $html);
        // 08:00 UTC is 10:00 in Blantyre.
        $this->assertStringContainsString('15 Nov 2026, 10:00', $html);
    }

    public function test_filter_by_action_group(): void
    {
        $this->entry('rate.created', 'Rate change');
        $this->entry('user.deactivated', 'Deactivated Someone');
        $this->entry('holiday.added', 'Added Christmas');

        $this->page(['group' => 'user'])->assertSee('Deactivated Someone')->assertDontSee('Rate change')->assertDontSee('Added Christmas');
        $this->page(['group' => 'rate'])->assertSee('Rate change')->assertDontSee('Deactivated Someone');
        $this->page(['group' => 'nonsense'])->assertSee('Rate change')->assertSee('Deactivated Someone');
    }

    public function test_the_date_range_is_inclusive_in_blantyre_time(): void
    {
        // Blantyre is UTC+2. 22:30 UTC on the 14th is 00:30 on the 15th there.
        $this->entry('rate.created', 'Just after midnight', null, '2026-11-14 22:30:00');
        $this->entry('rate.created', 'Late on the 15th', null, '2026-11-15 21:59:00');
        $this->entry('rate.created', 'Next day', null, '2026-11-15 22:00:00');
        $this->entry('rate.created', 'Before', null, '2026-11-14 21:59:00');

        $this->page(['from' => '2026-11-15', 'to' => '2026-11-15'])
            ->assertSee('Just after midnight')->assertSee('Late on the 15th')
            ->assertDontSee('Next day')->assertDontSee('Before');

        $this->page(['from' => '2026-11-16'])->assertSee('Next day')->assertDontSee('Late on the 15th');
        $this->page(['to' => '2026-11-14'])->assertSee('Before')->assertDontSee('Just after midnight');
    }

    public function test_search_by_actor_name_or_summary_with_literal_wildcards(): void
    {
        $bea = User::factory()->admin()->create(['name' => 'Bea Bursar']);
        $this->entry('rate.created', 'Changed the Masters rate', $this->admin);
        $this->entry('user.created', 'Invited Fred', $bea);
        $this->entry('settings.scripts_per_hour', '100% of scripts', $this->admin);

        $this->page(['q' => 'bursar'])->assertSee('Invited Fred')->assertDontSee('Changed the Masters rate');
        $this->page(['q' => 'MASTERS'])->assertSee('Changed the Masters rate')->assertDontSee('Invited Fred');
        $this->page(['q' => '%'])->assertSee('100% of scripts')->assertDontSee('Invited Fred')->assertDontSee('Changed the Masters rate');
        $this->page(['q' => '_'])->assertDontSee('Invited Fred');
    }

    public function test_search_text_is_capped_at_100_characters(): void
    {
        $this->entry('rate.created', str_repeat('a', 100));

        $this->page(['q' => str_repeat('a', 100).'zzzz'])->assertSee(str_repeat('a', 100));
    }

    public function test_paginated_at_25(): void
    {
        foreach (range(1, 30) as $i) {
            $this->entry('rate.created', "Entry {$i}", null, Carbon::parse('2026-11-01 08:00:00')->addMinutes($i)->toDateTimeString());
        }

        $first = $this->page();
        $this->assertCount(25, $first->viewData('entries')->items());
        $first->assertSee('Entry 30')->assertDontSee('Entry 5<', false);

        $this->assertCount(5, $this->page(['page' => 2])->viewData('entries')->items());
    }

    public function test_the_empty_message_is_escaped(): void
    {
        $this->page()->assertSee('Nothing has been recorded yet.');

        $this->page(['q' => '<b>x</b>'])
            ->assertSee('No entries match "&lt;b&gt;x&lt;/b&gt;".', false)
            ->assertDontSee('<b>x</b>', false);
    }

    public function test_the_query_count_does_not_grow_with_the_entries(): void
    {
        $count = function () {
            $this->page();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page();

            return count(DB::getQueryLog());
        };

        $this->entry('rate.created', 'One');
        $few = $count();

        foreach (range(1, 49) as $i) {
            $this->entry('rate.created', "More {$i}", User::factory()->admin()->create());
        }
        $many = $count();

        $this->assertSame($few, $many);
    }

    public function test_the_page_is_read_only(): void
    {
        $entry = $this->entry('rate.created', 'Kept');

        foreach (['post', 'patch', 'put', 'delete'] as $method) {
            $this->actingAs($this->admin)->{$method}(route('admin.audit.index'))->assertStatus(405);
        }

        $this->assertNotNull($entry->fresh());
    }
}
