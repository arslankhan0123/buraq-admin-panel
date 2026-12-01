<?php

namespace App\Models\TenantScoped;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends TenantModel
{
    protected $fillable = ['name', 'email', 'phone', 'registration_no', 'address', 'city', 'country', 'status'];

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
