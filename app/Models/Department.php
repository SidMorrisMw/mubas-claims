<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'code', 'code_2', 'code_3', 'name', 'email', 'school_code', 'synced_at'])]
class Department extends Model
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
