<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = ['created_by', 'name', 'email', 'phone', 'registration_no', 'address', 'city', 'country', 'status'];

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
