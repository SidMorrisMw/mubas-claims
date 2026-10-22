<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value', 'updated_by'])]
class AppSetting extends Model
{
    public const SCRIPTS_PER_HOUR = 'scripts_per_hour';

    public const DEFAULT_SCRIPTS_PER_HOUR = 6;

    public const REMIND_AFTER_DAYS = 'remind_after_days';

    public const DEFAULT_REMIND_AFTER_DAYS = 7;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->whereKey($key)->value('value') ?? $default;
    }

    public static function set(string $key, string $value, ?int $userId = null): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }

    /**
     * Marking is paid per this many scripts. Falls back to the default when
     * the key is absent or holds something unusable, so a bad row can never
     * divide by zero.
     */
    public static function scriptsPerHour(): int
    {
        $value = (int) static::get(self::SCRIPTS_PER_HOUR);

        return $value >= 1 ? $value : self::DEFAULT_SCRIPTS_PER_HOUR;
    }

    /** A stalled claim is reminded after this many whole days, and again every this many days. */
    public static function remindAfterDays(): int
    {
        $value = (int) static::get(self::REMIND_AFTER_DAYS);

        return $value >= 1 ? $value : self::DEFAULT_REMIND_AFTER_DAYS;
    }
}
