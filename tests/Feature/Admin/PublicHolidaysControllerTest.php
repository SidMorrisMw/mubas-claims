<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\PublicHolidayCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicHolidaysControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Independence Day', 'date' => '2026-07-06'],
        ]]);
    }

    public function test_the_seeded_list_renders_on_the_index_page(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.holidays.index'));

        $response->assertOk();
        $response->assertSee('Independence Day');
        $response->assertSee('06 Jul 2026');
    }

    public function test_admin_can_add_a_holiday(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.holidays.store'), [
            'name' => 'National Tree Planting Day',
            'date' => '2026-12-21',
        ]);

        $response->assertRedirect(route('admin.holidays.index'));

        $calendar = app(PublicHolidayCalendar::class);
        $this->assertNotNull($calendar->match('2026-12-21'));
    }

    public function test_adding_a_holiday_requires_a_name_and_a_valid_date(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.holidays.store'), [
            'name' => '',
            'date' => 'not-a-date',
        ]);

        $response->assertSessionHasErrors(['name', 'date']);
    }

    public function test_admin_can_remove_a_holiday(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->delete(route('admin.holidays.destroy', 1));

        $response->assertRedirect(route('admin.holidays.index'));

        $calendar = app(PublicHolidayCalendar::class);
        $this->assertNull($calendar->match('2026-07-06'));
    }

    public function test_a_lecturer_cannot_access_the_public_holidays_screen(): void
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);

        $response = $this->actingAs($lecturer)->get(route('admin.holidays.index'));

        $response->assertForbidden();
    }
}
