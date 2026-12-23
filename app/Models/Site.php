<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Site extends Model
{
    protected $fillable = ['created_by', 'company_id', 'name', 'code', 'address', 'city', 'latitude', 'longitude', 'contact_person', 'contact_phone', 'status'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
