<?php

namespace Tests\Feature\Lecturer;

use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    public function test_dashboard_renders_with_sessions(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'teacher_name' => 'Enock Nkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2025/2026', 'start_date' => '2025-09-01']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to Software Engineering', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('Intro to Software Engineering');
        $response->assertSee('07:30 - 09:20');
        // Semester labels are cleaned of stray commas for display.
        $response->assertSee('Semester 1 2025/2026');
        $response->assertDontSee('timetable_username', false);
        $response->assertDontSee('semester_id', false);
    }

    public function test_dashboard_shows_not_linked_message_when_no_timetable_username(): void
    {
        $user = User::factory()->create(['timetable_username' => null]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee("isn't linked to the timetable system", false);
        $response->assertSee('Contact your Head of Department');
    }

    public function test_dashboard_shows_friendly_notice_when_the_api_is_down(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response('down', 500),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        // Never a hard error page — always a 200 with a helpful message.
        $response->assertOk();
        $response->assertSee("couldn't reach the timetable system", false);
        $response->assertDontSee('Exception', false);
        $response->assertDontSee('Whoops', false);
    }

    public function test_refresh_respects_rate_limit_of_five_per_hour(): void
    {
        $user = User::factory()->create(['timetable_username' => null]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('lecturer.timetable.refresh'));
        }

        $response = $this->actingAs($user)->post(route('lecturer.timetable.refresh'));

        $response->assertRedirect(route('lecturer.dashboard'));
        $response->assertSessionHas('timetable_notice');
        $this->assertStringContainsString('refresh limit', session('timetable_notice'));
    }
}
