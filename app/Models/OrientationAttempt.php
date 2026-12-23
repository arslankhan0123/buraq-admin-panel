<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrientationAttempt extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['passed' => 'boolean', 'attempted_at' => 'datetime'];
    }
}
