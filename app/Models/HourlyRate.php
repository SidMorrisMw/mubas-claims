<?php

namespace App\Models;

use App\Enums\Qualification;
use App\Exceptions\NoApplicableRateException;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['qualification', 'rate_per_hour', 'effective_from', 'created_by'])]
class HourlyRate extends Model
{
    protected function casts(): array
    {
        return [
            'qualification' => Qualification::class,
            'rate_per_hour' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The rate row applicable to a qualification on a given date: the
     * latest effective_from that is on or before $date. Returns null
     * explicitly when nothing applies — callers must not treat that as zero.
     */
    public static function resolveFor(Qualification $qualification, DateTimeInterface|string $date): ?self
    {
        $date = Carbon::parse($date);

        return static::query()
            ->where('qualification', $qualification)
            ->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Same resolution, but fails loudly instead of returning null — for
     * call sites (like claim total calculation) where a missing rate must
     * never be allowed to silently become zero.
     *
     * @throws NoApplicableRateException
     */
    public static function resolveRatePerHourOrFail(Qualification $qualification, DateTimeInterface|string $date): string
    {
        $rate = static::resolveFor($qualification, $date);

        if (! $rate) {
            $when = ($date instanceof CarbonInterface ? $date : Carbon::parse($date))->toDateString();

            throw new NoApplicableRateException(
                "No hourly rate is set for {$qualification->value} on or before {$when}."
            );
        }

        return $rate->rate_per_hour;
    }
}
