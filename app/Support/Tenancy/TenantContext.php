<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use App\Models\TenantScoped\TenantUser;

/**
 * Who is acting inside the tenant area: the tenant owner, or one of the
 * tenant's own users (admin / manager / staff).
 */
class TenantContext
{
    public ?Tenant $tenant = null;

    public Tenant|TenantUser|null $actor = null;

    /**
     * Which roles may do what. The tenant owner can do everything.
     *
     * @var array<string, list<string>>
     */
    public const ABILITIES = [
        'manage-users' => ['admin'],
        'manage-settings' => ['admin'],
        'manage-records' => ['admin', 'manager'],
        'view-locations' => ['admin', 'manager'],
    ];

    public function isOwner(): bool
    {
        return $this->actor instanceof Tenant;
    }

    public function role(): string
    {
        return $this->isOwner() ? 'owner' : ($this->actor?->role ?? 'staff');
    }

    public function roleLabel(): string
    {
        return $this->isOwner() ? 'Owner' : (TenantUser::ROLES[$this->role()] ?? ucfirst($this->role()));
    }

    public function name(): string
    {
        return $this->isOwner() ? $this->tenant->owner_name : (string) $this->actor?->name;
    }

    public function email(): string
    {
        return (string) $this->actor?->email;
    }

    public function can(string $ability): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        return in_array($this->role(), self::ABILITIES[$ability] ?? [], true);
    }
}
