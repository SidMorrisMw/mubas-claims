<?php

namespace Database\Seeders;

use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Throwable;

class HourlyRateSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::where('role', UserRole::Admin)->first();

        if (! $admin) {
            $this->command?->warn('HourlyRateSeeder: no admin user found — skipping.');

            return;
        }

        $activeSemester = Semester::where('status', 'active')->orderBy('start_date')->first();
        $effectiveFrom = $this->normalizeDate($activeSemester?->start_date) ?? now()->toDateString();

        if (! $activeSemester) {
            $this->command?->warn('HourlyRateSeeder: no active semester found — defaulting effective_from to today.');
        } elseif ($this->normalizeDate($activeSemester->start_date) === null) {
            $this->command?->warn("HourlyRateSeeder: active semester #{$activeSemester->id} has an unparseable start_date — defaulting effective_from to today.");
        }

        $ratesPerHour = [
            Qualification::PhD->value => 24000,
            Qualification::Masters->value => 17000,
            Qualification::Bachelors->value => 8000,
        ];

        // updateOrCreate, not create: re-running this seeder must not insert
        // duplicate rows for the same qualification/effective_from. This is
        // only safe because these are fixed seed values — real rate changes
        // via the admin form still always insert (see RatesController).
        //
        // $effectiveFrom must be normalized to a plain Y-m-d string above:
        // semesters.start_date is stored as whatever raw string the
        // timetable API returned (it can be a full ISO timestamp), and
        // matching against that raw value against a plain DATE column never
        // finds the row it just inserted, defeating updateOrCreate silently.
        foreach ($ratesPerHour as $qualification => $ratePerHour) {
            HourlyRate::updateOrCreate(
                [
                    'qualification' => $qualification,
                    'effective_from' => $effectiveFrom,
                ],
                [
                    'rate_per_hour' => $ratePerHour,
                    'created_by' => $admin->id,
                ]
            );
        }
    }

    protected function normalizeDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
