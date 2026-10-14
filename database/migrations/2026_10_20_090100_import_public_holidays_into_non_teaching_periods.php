<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Copies the current public holiday list into non_teaching_periods as
     * one-day rows. Reads the same source the old calendar did (the
     * admin-edited JSON file if it exists, otherwise config/holidays.php),
     * without depending on that class so it keeps working once it is gone.
     * A row that already exists (same name and dates) is skipped, so
     * running this twice is safe. The JSON file and config are left alone.
     */
    public function up(): void
    {
        $disk = Storage::disk('local');

        if ($disk->exists('public-holidays.json')) {
            $decoded = json_decode($disk->get('public-holidays.json') ?? '', true);
            $holidays = is_array($decoded) ? $decoded : [];
        } else {
            $holidays = config('holidays.list', []);
        }

        foreach ($holidays as $holiday) {
            if (empty($holiday['name']) || empty($holiday['date'])) {
                continue;
            }

            $date = Carbon::parse($holiday['date'])->toDateString();

            $exists = DB::table('non_teaching_periods')
                ->where('name', $holiday['name'])
                ->where('start_date', $date)
                ->where('end_date', $date)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('non_teaching_periods')->insert([
                'name' => $holiday['name'],
                'start_date' => $date,
                'end_date' => $date,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Left empty on purpose: the admin may have edited the imported rows,
     * and dropping the table is the create migration's job.
     */
    public function down(): void
    {
        //
    }
};
