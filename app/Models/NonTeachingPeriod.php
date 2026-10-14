<?php

namespace App\Models;

use App\Services\NonTeachingPeriods;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'start_date', 'end_date'])]
class NonTeachingPeriod extends Model
{
    protected static function booted(): void
    {
        $flush = fn () => app(NonTeachingPeriods::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function isSingleDay(): bool
    {
        return $this->start_date->toDateString() === $this->end_date->toDateString();
    }
}
