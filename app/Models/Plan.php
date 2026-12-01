<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /**
     * Feature flags a plan can switch on. Limits (users / companies / sites)
     * are numeric columns on the plan itself.
     */
    public const FEATURES = [
        'smtp_settings' => 'Custom SMTP settings',
        'user_roles' => 'Team roles (admin / manager / staff)',
        'staff_login' => 'Staff can log in',
        'reports' => 'Dashboard analytics',
        'priority_support' => 'Priority support',
    ];

    /** A max_* value of 0 means "unlimited". */
    public const UNLIMITED = 0;

    protected $fillable = [
        'name', 'slug', 'description', 'price', 'billing_cycle', 'duration_days',
        'max_users', 'max_companies', 'max_sites', 'features', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_active' => 'boolean',
            'price' => 'decimal:2',
        ];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** Human label for a limit value: the number, or "Unlimited". */
    public static function limitText(int $value): string
    {
        return $value === self::UNLIMITED ? 'Unlimited' : number_format($value);
    }

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }
}
