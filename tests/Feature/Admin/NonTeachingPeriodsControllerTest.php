<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\NonTeachingPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NonTeachingPeriodsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_renders_single_days_and_ranges(): void
    {
        NonTeachingPeriod::create(['name' => 'Independence Day', 'start_date' => '2026-07-06', 'end_date' => '2026-07-06']);
        NonTeachingPeriod::create(['name' => 'Midsemester Break', 'start_date' => '2026-10-05', 'end_date' => '2026-10-09']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.periods.index'))
            ->assertOk()
            ->assertSee('Independence Day')
            ->assertSee('Mon, 06 Jul 2026')
            ->assertSee('Midsemester Break')
            ->assertSee('05 Oct 2026 to 09 Oct 2026');
    }

    public function test_an_empty_list_renders_a_friendly_message(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.periods.index'))
            ->assertOk()
            ->assertSee('None added yet');
    }

    public function test_admin_can_add_a_range(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.periods.store'), [
                'name' => 'Midsemester Break',
                'start_date' => '2026-10-05',
                'end_date' => '2026-10-09',
            ])
            ->assertRedirect(route('admin.periods.index'));

        $period = NonTeachingPeriod::firstOrFail();
        $this->assertSame('Midsemester Break', $period->name);
        $this->assertSame('2026-10-05', $period->start_date->toDateString());
        $this->assertSame('2026-10-09', $period->end_date->toDateString());
    }

    public function test_an_empty_end_date_means_a_single_day(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.periods.store'), ['name' => 'Christmas Day', 'start_date' => '2026-12-25']);

        $period = NonTeachingPeriod::firstOrFail();
        $this->assertTrue($period->isSingleDay());
        $this->assertSame('2026-12-25', $period->end_date->toDateString());
    }

    public function test_a_name_and_start_date_are_required(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.periods.store'), ['name' => '', 'start_date' => 'not-a-date'])
            ->assertSessionHasErrors(['name', 'start_date']);

        $this->assertSame(0, NonTeachingPeriod::count());
    }

    public function test_the_end_date_cannot_be_before_the_start_date(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.periods.store'), [
                'name' => 'Backwards',
                'start_date' => '2026-10-09',
                'end_date' => '2026-10-05',
            ])
            ->assertSessionHasErrors('end_date');

        $this->assertSame(0, NonTeachingPeriod::count());
    }

    public function test_admin_can_remove_a_period(): void
    {
        $period = NonTeachingPeriod::create(['name' => 'Old', 'start_date' => '2026-07-06', 'end_date' => '2026-07-06']);

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.periods.destroy', $period))
            ->assertRedirect(route('admin.periods.index'));

        $this->assertSame(0, NonTeachingPeriod::count());
    }

    public function test_every_other_role_gets_403_and_a_guest_goes_to_login(): void
    {
        $period = NonTeachingPeriod::create(['name' => 'Keep', 'start_date' => '2026-07-06', 'end_date' => '2026-07-06']);

        foreach ([UserRole::Lecturer, UserRole::Hod, UserRole::Dean, UserRole::Finance] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get(route('admin.periods.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.periods.store'), ['name' => 'X', 'start_date' => '2026-01-01'])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.periods.destroy', $period))->assertForbidden();
        }

        $this->assertSame(1, NonTeachingPeriod::count());

        auth()->logout();
        $this->get(route('admin.periods.index'))->assertRedirect(route('login'));
    }
}
