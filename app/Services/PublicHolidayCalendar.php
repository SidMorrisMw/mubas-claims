<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The list of non-teaching (public holiday) dates, and the one piece of
 * logic anything else needs from it: does a given date fall on one.
 *
 * No migration, no Eloquent model — this is informational configuration,
 * not a relational concern (Phase M decision). config('holidays.list') is
 * the seeded starting point; the moment an admin adds or removes an entry,
 * the effective list moves to a single JSON file on the private disk and
 * the config is no longer consulted. That file is deliberately outside
 * version control (storage/app is gitignored) since from that point on it
 * holds this deployment's actual, admin-edited state, not shipped defaults.
 */
class PublicHolidayCalendar
{
    protected const DISK = 'local';

    protected const FILE = 'public-holidays.json';

    /**
     * @return list<array{id: int, name: string, date: string}>
     */
    public function all(): array
    {
        if (! Storage::disk(self::DISK)->exists(self::FILE)) {
            return config('holidays.list', []);
        }

        $decoded = json_decode(Storage::disk(self::DISK)->get(self::FILE) ?? '', true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The holiday entry whose date matches, or null if the date is an
     * ordinary teaching day. This is the one thing the claim builder needs
     * to decide a session's default tick state and label.
     *
     * @return array{id: int, name: string, date: string}|null
     */
    public function match(CarbonInterface|string $date): ?array
    {
        $target = $date instanceof CarbonInterface ? $date->toDateString() : Carbon::parse($date)->toDateString();

        foreach ($this->all() as $holiday) {
            if ($holiday['date'] === $target) {
                return $holiday;
            }
        }

        return null;
    }

    /**
     * @return array{id: int, name: string, date: string}
     */
    public function add(string $name, string $date): array
    {
        $holidays = $this->all();
        $nextId = collect($holidays)->max('id') ?? 0;

        $holiday = ['id' => $nextId + 1, 'name' => $name, 'date' => Carbon::parse($date)->toDateString()];
        $holidays[] = $holiday;

        $this->persist($holidays);

        return $holiday;
    }

    public function remove(int $id): void
    {
        $holidays = array_values(array_filter(
            $this->all(),
            fn (array $holiday) => $holiday['id'] !== $id
        ));

        $this->persist($holidays);
    }

    /**
     * @param  list<array{id: int, name: string, date: string}>  $holidays
     */
    protected function persist(array $holidays): void
    {
        usort($holidays, fn (array $a, array $b) => $a['date'] <=> $b['date']);

        Storage::disk(self::DISK)->put(self::FILE, json_encode(array_values($holidays), JSON_PRETTY_PRINT));
    }
}
