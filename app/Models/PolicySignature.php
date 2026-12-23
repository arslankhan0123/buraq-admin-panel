<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PolicySignature extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['signed_on' => 'date'];
    }
}
