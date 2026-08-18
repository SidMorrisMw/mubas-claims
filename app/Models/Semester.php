<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['external_id', 'name', 'start_date', 'end_date', 'academic_year_id', 'status', 'synced_at'])]
class Semester extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }
}
