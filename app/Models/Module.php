<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'code', 'name', 'department_code', 'department_name', 'department_id', 'synced_at'])]
class Module extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }
}
