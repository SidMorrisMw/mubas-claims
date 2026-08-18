<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Morrice Nkhoma',
            'email' => 'lecturer@mubas.ac.mw',
            'role' => UserRole::Lecturer,
            'department_code' => 'CSIS',
            'qualification' => 'Masters',
            'timetable_username' => 'mnkhoma',
            'password' => 'password',
        ]);

        User::factory()->create([
            'name' => 'Dr. D. Manda',
            'email' => 'hod@mubas.ac.mw',
            'role' => UserRole::Hod,
            'department_code' => 'CSIS',
            'password' => 'password',
        ]);

        User::factory()->create([
            'name' => 'Dr. A. Chirwa',
            'email' => 'dean@mubas.ac.mw',
            'role' => UserRole::Dean,
            'school_code' => 'SST',
            'password' => 'password',
        ]);

        User::factory()->create([
            'name' => 'Grace Kamanga',
            'email' => 'finance@mubas.ac.mw',
            'role' => UserRole::Finance,
            'password' => 'password',
        ]);

        User::factory()->create([
            'name' => 'System Admin',
            'email' => 'admin@mubas.ac.mw',
            'role' => UserRole::Admin,
            'password' => 'password',
        ]);

        $this->call(HourlyRateSeeder::class);
    }
}
