<?php

namespace Tests\Feature;

use App\Services\MarkingHours;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarkingHoursTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int}>
     */
    public static function cases(): array
    {
        return [
            'no scripts' => [0, 6, 0],
            'under half an hour rounds down' => [2, 6, 0],
            'exactly half an hour rounds up' => [3, 6, 1],
            '8 scripts is 1.33 hours, so 1' => [8, 6, 1],
            'exactly one hour' => [6, 6, 1],
            '9 scripts is 1.5 hours, so 2' => [9, 6, 2],
            '30 scripts is exactly 5' => [30, 6, 5],
            'another per-hour value' => [25, 10, 3],
            'one script per hour' => [7, 1, 7],
        ];
    }

    #[DataProvider('cases')]
    public function test_marking_hours_round_half_up(int $scripts, int $perHour, int $expected): void
    {
        $this->assertSame($expected, MarkingHours::forScripts($scripts, $perHour));
    }

    public function test_it_rejects_a_scripts_per_hour_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MarkingHours::forScripts(10, 0);
    }
}
