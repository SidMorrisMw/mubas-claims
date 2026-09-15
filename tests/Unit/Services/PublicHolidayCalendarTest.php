<?php

namespace Tests\Unit\Services;

use App\Services\PublicHolidayCalendar;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicHolidayCalendarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Independence Day', 'date' => '2026-07-06'],
            ['id' => 2, 'name' => 'Christmas Day', 'date' => '2026-12-25'],
        ]]);
    }

    public function test_a_date_on_the_seeded_list_matches(): void
    {
        $calendar = new PublicHolidayCalendar;

        $match = $calendar->match('2026-07-06');

        $this->assertNotNull($match);
        $this->assertSame('Independence Day', $match['name']);
    }

    public function test_an_ordinary_date_does_not_match(): void
    {
        $calendar = new PublicHolidayCalendar;

        $this->assertNull($calendar->match('2026-07-07'));
    }

    public function test_adding_a_holiday_makes_it_match_immediately(): void
    {
        $calendar = new PublicHolidayCalendar;

        $calendar->add('Extra Public Holiday', '2026-08-19');

        $match = $calendar->match('2026-08-19');
        $this->assertNotNull($match);
        $this->assertSame('Extra Public Holiday', $match['name']);

        // The seeded entries are still there — adding never drops them.
        $this->assertNotNull($calendar->match('2026-07-06'));
    }

    public function test_removing_a_seeded_holiday_by_id_stops_it_matching(): void
    {
        $calendar = new PublicHolidayCalendar;

        $calendar->remove(1); // Independence Day, from the seeded config list.

        $this->assertNull($calendar->match('2026-07-06'));
        // Unrelated entry survives.
        $this->assertNotNull($calendar->match('2026-12-25'));
    }

    public function test_add_then_remove_round_trips_correctly(): void
    {
        $calendar = new PublicHolidayCalendar;

        $added = $calendar->add('One-off Closure', '2026-09-20');
        $this->assertNotNull($calendar->match('2026-09-20'));

        $calendar->remove($added['id']);
        $this->assertNull($calendar->match('2026-09-20'));
    }

    public function test_all_returns_the_seeded_config_list_before_any_admin_edit(): void
    {
        $calendar = new PublicHolidayCalendar;

        $names = collect($calendar->all())->pluck('name')->all();

        $this->assertSame(['Independence Day', 'Christmas Day'], $names);
    }
}
