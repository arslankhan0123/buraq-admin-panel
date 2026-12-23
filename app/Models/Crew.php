<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Crew extends Model
{
    protected $fillable = ['created_by', 'title', 'description'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'crew_user')->withTimestamps();
    }
}
