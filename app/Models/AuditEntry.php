<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the admin audit log. Written only through App\Services\AuditLog,
 * never edited, so there is no updated_at.
 */
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'summary', 'meta', 'created_at'])]
class AuditEntry extends Model
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
