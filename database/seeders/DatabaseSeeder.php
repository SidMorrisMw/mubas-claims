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

        // One Dean per school — school_code matches schools.code exactly,
        // which is how ClaimDecisionService resolves who a HOD-approved
        // claim routes to next.
        foreach ([
            ['name' => 'Dr. A. Chirwa', 'email' => 'dean-sost@mubas.ac.mw', 'school_code' => 'SOST'],
            ['name' => 'Dr. B. Mvula', 'email' => 'dean-soe@mubas.ac.mw', 'school_code' => 'SOE'],
            ['name' => 'Dr. C. Gondwe', 'email' => 'dean-sobes@mubas.ac.mw', 'school_code' => 'SOBES'],
            ['name' => 'Dr. F. Kaunda', 'email' => 'dean-sobe@mubas.ac.mw', 'school_code' => 'SOBE'],
            ['name' => 'Dr. G. Mbewe', 'email' => 'dean-soecom@mubas.ac.mw', 'school_code' => 'SOECOM'],
        ] as $dean) {
            User::factory()->create(array_merge($dean, [
                'role' => UserRole::Dean,
                'password' => 'password',
            ]));
        }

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
