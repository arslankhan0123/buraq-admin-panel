<?php

namespace App\Models\TenantScoped;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Site extends TenantModel
{
    protected $fillable = ['company_id', 'name', 'code', 'address', 'city', 'contact_person', 'contact_phone', 'status'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
