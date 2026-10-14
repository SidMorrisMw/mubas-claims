<?php

namespace Tests\Feature;

use App\Models\NonTeachingPeriod;
use App\Services\NonTeachingPeriods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NonTeachingPeriodsTest extends TestCase
{
    use RefreshDatabase;

    protected function makePeriod(string $name, string $start, string $end): NonTeachingPeriod
    {
        return NonTeachingPeriod::create(['name' => $name, 'start_date' => $start, 'end_date' => $end]);
    }

    public function test_a_date_inside_a_period_matches_including_both_ends(): void
    {
        $this->makePeriod('Midsemester Break', '2026-10-05', '2026-10-09');
        $service = app(NonTeachingPeriods::class);

        $this->assertSame('Midsemester Break', $service->forDate('2026-10-05')?->name);
        $this->assertSame('Midsemester Break', $service->forDate('2026-10-07')?->name);
        $this->assertSame('Midsemester Break', $service->forDate(Carbon::parse('2026-10-09'))?->name);
        $this->assertNull($service->forDate('2026-10-04'));
        $this->assertNull($service->forDate('2026-10-10'));
    }

    public function test_a_single_day_holiday_matches_only_that_day(): void
    {
        $this->makePeriod('Independence Day', '2026-07-06', '2026-07-06');
        $service = app(NonTeachingPeriods::class);

        $this->assertNotNull($service->forDate('2026-07-06'));
        $this->assertNull($service->forDate('2026-07-07'));
    }

    public function test_overlapping_periods_return_the_one_that_starts_first(): void
    {
        $this->makePeriod('Study week', '2026-11-02', '2026-11-20');
        $this->makePeriod('Teaching ended (study week, exams)', '2026-10-30', '2026-12-18');
        $this->makePeriod('Holiday inside', '2026-11-05', '2026-11-05');

        $match = app(NonTeachingPeriods::class)->forDate('2026-11-05');

        $this->assertSame('Teaching ended (study week, exams)', $match->name);
    }

    public function test_overlapping_periods_with_the_same_start_return_the_lowest_id(): void
    {
        $first = $this->makePeriod('First', '2026-10-05', '2026-10-09');
        $this->makePeriod('Second', '2026-10-05', '2026-10-12');

        $this->assertSame($first->id, app(NonTeachingPeriods::class)->forDate('2026-10-06')->id);
    }

    public function test_many_lookups_cost_one_query(): void
    {
        $this->makePeriod('Break', '2026-10-05', '2026-10-09');
        $service = app(NonTeachingPeriods::class);

        DB::enableQueryLog();
        foreach (range(1, 28) as $day) {
            $service->forDate(sprintf('2026-10-%02d', $day));
        }

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_adding_and_removing_is_seen_immediately_by_the_same_instance(): void
    {
        $service = app(NonTeachingPeriods::class);
        $this->assertNull($service->forDate('2026-10-06'));

        $period = $service->add('Break', '2026-10-05', '2026-10-09');
        $this->assertNotNull($service->forDate('2026-10-06'));

        $service->remove($period);
        $this->assertNull($service->forDate('2026-10-06'));
    }

    public function test_the_holiday_import_is_one_day_rows_and_safe_to_run_twice(): void
    {
        Storage::fake('local');
        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Independence Day', 'date' => '2026-07-06'],
            ['id' => 2, 'name' => 'Christmas Day', 'date' => '2026-12-25'],
        ]]);

        $migration = require database_path('migrations/2026_10_20_090100_import_public_holidays_into_non_teaching_periods.php');

        $migration->up();
        $migration->up();

        $this->assertSame(2, NonTeachingPeriod::count());

        $independence = NonTeachingPeriod::where('name', 'Independence Day')->firstOrFail();
        $this->assertTrue($independence->isSingleDay());
        $this->assertSame('2026-07-06', $independence->start_date->toDateString());
    }

    public function test_the_import_prefers_the_admin_edited_json_file_and_leaves_it_alone(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('public-holidays.json', json_encode([
            ['id' => 1, 'name' => 'Edited Holiday', 'date' => '2026-08-17'],
        ]));
        config(['holidays.list' => [['id' => 9, 'name' => 'From Config', 'date' => '2026-01-01']]]);

        $migration = require database_path('migrations/2026_10_20_090100_import_public_holidays_into_non_teaching_periods.php');
        $migration->up();

        $this->assertSame(['Edited Holiday'], NonTeachingPeriod::pluck('name')->all());
        $this->assertTrue(Storage::disk('local')->exists('public-holidays.json'));
    }
}
