<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TimetableSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function fakeApi(array $lecturers = []): void
    {
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);

        Http::fake([
            'https://timetable.test/api/v1/schools' => Http::response(['data' => [
                ['id' => 1, 'code' => 'SCI', 'name' => 'School of Science (API)', 'email' => 'api-school@mubas.test'],
            ]]),
            'https://timetable.test/api/v1/departments' => Http::response(['data' => [
                ['id' => 1, 'code' => 'CS', 'name' => 'Computer Science (API)', 'email' => 'api-cs@mubas.test', 'school_code' => 'SCI'],
                ['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'email' => 'api-is@mubas.test', 'school_code' => 'SCI'],
                ['id' => 3, 'code' => 'ME', 'name' => 'Mechanical', 'email' => null, 'school_code' => 'SCI'],
            ]]),
            'https://timetable.test/api/v1/lecturers' => Http::response(['data' => $lecturers]),
            'https://timetable.test/api/v1/*' => Http::response(['data' => []]),
        ]);
    }

    public function test_a_hand_set_department_email_survives_the_sync_and_an_empty_one_is_filled(): void
    {
        $this->fakeApi();
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'email' => 'hod.cs@mubas.test']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'email' => null]);
        Department::create(['id' => 3, 'code' => 'ME', 'name' => 'Mechanical', 'email' => 'hand@mubas.test']);

        $this->artisan('timetable:sync')->assertSuccessful();

        $this->assertSame('hod.cs@mubas.test', Department::find(1)->email, 'a hand-set email is kept');
        $this->assertSame('api-is@mubas.test', Department::find(2)->email, 'an empty email is filled');
        $this->assertSame('hand@mubas.test', Department::find(3)->email, 'an empty API email never blanks a local one');
        // Everything else about the department still syncs.
        $this->assertSame('Computer Science (API)', Department::find(1)->name);
    }

    public function test_a_school_email_is_never_touched_by_the_sync(): void
    {
        $this->fakeApi();
        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'Science', 'email' => 'dean.sci@mubas.test']);

        $this->artisan('timetable:sync')->assertSuccessful();

        $this->assertSame('dean.sci@mubas.test', School::find(1)->email);
        $this->assertSame('School of Science (API)', School::find(1)->name);
    }

    public function test_the_sync_never_touches_users(): void
    {
        $this->fakeApi([['username' => 'enkhoma', 'teacher_name' => 'API Name', 'email' => 'api@mubas.test', 'department_code' => 'IS', 'modules' => []]]);
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer, 'department_code' => 'CS', 'qualification' => 'Masters',
            'teaches_odel' => true, 'timetable_username' => 'enkhoma', 'name' => 'Hand Name', 'email' => 'hand@mubas.test',
        ]);

        $this->artisan('timetable:sync')->assertSuccessful();

        $fresh = $lecturer->fresh();
        $this->assertSame(UserRole::Lecturer, $fresh->role);
        $this->assertSame('Masters', $fresh->qualification->value);
        $this->assertTrue($fresh->teaches_odel);
        $this->assertSame('CS', $fresh->department_code);
        $this->assertSame('Hand Name', $fresh->name);
        $this->assertSame('hand@mubas.test', $fresh->email);
        // The synced lecturer record is a separate table.
        $this->assertSame('API Name', \App\Models\TimetableLecturer::where('username', 'enkhoma')->value('teacher_name'));
    }
}
