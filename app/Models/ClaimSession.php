<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\InvigilationType;
use App\Enums\SessionSource;
use App\Observers\ClaimSessionObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(ClaimSessionObserver::class)]
#[Fillable([
    'claim_id', 'source', 'activity_type', 'invigilation_type', 'is_odel', 'session_date', 'day', 'time',
    'module_code', 'module_name', 'class_code', 'room', 'semester_id', 'semester_name',
    'hours', 'student_count', 'script_count', 'description', 'confirmed', 'stale',
    'lecturer_note', 'evidence_path', 'evidence_filename', 'override_reason', 'override_period_name',
])]
class ClaimSession extends Model
{
    protected function casts(): array
    {
        return [
            'source' => SessionSource::class,
            'activity_type' => ActivityType::class,
            'invigilation_type' => InvigilationType::class,
            'session_date' => 'date',
            'hours' => 'decimal:2',
            'student_count' => 'integer',
            'script_count' => 'integer',
            'confirmed' => 'boolean',
            'stale' => 'boolean',
            'is_odel' => 'boolean',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }
}
