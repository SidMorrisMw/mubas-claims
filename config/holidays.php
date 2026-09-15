<?php

// Default public holiday list — the starting point PublicHolidayCalendar
// returns until an admin adds or removes anything, at which point the
// effective list moves to storage/app/private/public-holidays.json and
// this file is no longer consulted. Single dates only (see Phase M notes);
// midsemester break / study week are a separate, not-yet-decided concern.
//
// Fixed-date Malawian public holidays for 2026. Two are NOT calendar-fixed
// in the same way as the rest and need admin/HR confirmation before relying
// on them for real claims:
//   - Mother's Day: seeded as 15 Oct 2026, best available date, not fully verified.
//   - National Tree Planting Day: seeded as 21 Dec 2026, best available date, not fully verified.
return [
    'list' => [
        ['id' => 1, 'name' => "New Year's Day", 'date' => '2026-01-01'],
        ['id' => 2, 'name' => 'Chilembwe Day', 'date' => '2026-01-15'],
        ['id' => 3, 'name' => "Martyrs' Day", 'date' => '2026-03-03'],
        ['id' => 4, 'name' => 'Labour Day', 'date' => '2026-05-01'],
        ['id' => 5, 'name' => 'Kamuzu Day', 'date' => '2026-05-14'],
        ['id' => 6, 'name' => 'Freedom Day', 'date' => '2026-06-14'],
        ['id' => 7, 'name' => 'Independence Day', 'date' => '2026-07-06'],
        ['id' => 8, 'name' => "Mother's Day", 'date' => '2026-10-15'],
        ['id' => 9, 'name' => 'National Tree Planting Day', 'date' => '2026-12-21'],
        ['id' => 10, 'name' => 'Christmas Day', 'date' => '2026-12-25'],
    ],
];
