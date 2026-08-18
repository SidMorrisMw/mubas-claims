<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table(name: 'classes')]
#[Fillable(['id', 'code', 'name', 'synced_at'])]
class SchoolClass extends Model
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
