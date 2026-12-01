<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A tenant (customer organisation). The record lives in the central
 * database and doubles as the tenant owner's login. Everything the tenant
 * creates (users, companies, sites, settings) lives in its own database.
 */
class Tenant extends Authenticatable
{
    use Notifiable;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'slug', 'owner_name', 'email', 'password', 'phone', 'database',
        'plan_id', 'status', 'subscription_starts_at', 'subscription_ends_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'subscription_starts_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function directoryEntries(): HasMany
    {
        return $this->hasMany(TenantUserDirectory::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function subscriptionExpired(): bool
    {
        return $this->subscription_ends_at !== null && $this->subscription_ends_at->isPast();
    }

    public function subscriptionActive(): bool
    {
        return ! $this->isSuspended() && $this->plan_id !== null && ! $this->subscriptionExpired();
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) $this->plan?->hasFeature($feature);
    }

    public function limit(string $resource): int
    {
        return (int) ($this->plan?->{'max_'.$resource} ?? 0);
    }

    public function daysLeft(): ?int
    {
        if (! $this->subscription_ends_at) {
            return null;
        }

        return max(0, (int) now()->diffInDays($this->subscription_ends_at, false));
    }
}
