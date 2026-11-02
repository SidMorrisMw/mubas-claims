<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardGreetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_greeting_uses_the_first_name_after_a_title(): void
    {
        TimetableLecturer::create(['username' => 'gmakondi', 'modules' => []]);
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'name' => 'Mr Giovannie Makondi', 'timetable_username' => 'gmakondi']);

        $this->actingAs($user)->get(route('lecturer.dashboard'))->assertOk()
            ->assertSee('Welcome back, Giovannie')
            ->assertDontSee('Welcome back, Mr<', false);
    }
}
