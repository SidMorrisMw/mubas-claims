<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['username', 'teacher_name', 'email', 'department_code', 'department_code_2', 'modules', 'synced_at'])]
class TimetableLecturer extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'modules' => 'array',
            'synced_at' => 'datetime',
        ];
    }
}
