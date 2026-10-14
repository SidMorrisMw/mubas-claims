<?php

namespace Tests\Feature\Admin;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScriptsPerHourSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_rates_page_shows_the_default_when_nothing_is_stored(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.rates.index'))
            ->assertOk()
            ->assertSee('Scripts per hour')
            ->assertSee('value="6"', false);
    }

    public function test_an_admin_can_change_it(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 8])
            ->assertRedirect(route('admin.rates.index'));

        $this->assertSame(8, AppSetting::scriptsPerHour());
        $this->assertSame($admin->id, AppSetting::find(AppSetting::SCRIPTS_PER_HOUR)->updated_by);
    }

    public function test_zero_and_non_numbers_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 0])
            ->assertSessionHasErrors('scripts_per_hour');
        $this->actingAs($admin)->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 'six'])
            ->assertSessionHasErrors('scripts_per_hour');

        $this->assertNull(AppSetting::find(AppSetting::SCRIPTS_PER_HOUR));
    }

    public function test_a_lecturer_cannot_change_it(): void
    {
        $lecturer = User::factory()->create();

        $this->actingAs($lecturer)
            ->patch(route('admin.rates.scriptsPerHour.update'), ['scripts_per_hour' => 3])
            ->assertForbidden();

        $this->assertNull(AppSetting::find(AppSetting::SCRIPTS_PER_HOUR));
    }
}
