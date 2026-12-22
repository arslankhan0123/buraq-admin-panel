<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Every person who can sign in: the admin seeded at install time and the
 * users created from the panel. Roles: master_admin, admin, manager, staff.
 */
#[Fillable(['name', 'email', 'phone', 'role', 'status', 'permissions', 'password', 'email_verified_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_MASTER = 'master_admin';

    public const ROLE_ADMIN = 'admin';

    /** Roles that can do everything in the panel (no permissions need to be ticked for them). */
    public const ADMIN_ROLES = [self::ROLE_MASTER, self::ROLE_ADMIN];

    public const ROLES = [
        'master_admin' => 'Master admin',
        'admin' => 'Admin',
        'manager' => 'Manager',
        'staff' => 'Staff',
    ];

    /**
     * Every module and the actions that can be granted on it.
     * A permission key is "<module>.<action>", e.g. "companies.edit".
     *
     * @var array<string, array{label: string, actions: array<string, string>}>
     */
    public const MODULES = [
        'users' => ['label' => 'Users', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'companies' => ['label' => 'Companies', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'sites' => ['label' => 'Sites', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'locations' => ['label' => 'Live locations', 'actions' => ['view' => 'View']],
        'forms' => ['label' => 'Forms', 'actions' => ['view' => 'View & fill', 'submissions' => 'See submissions', 'create' => 'Build', 'edit' => 'Edit', 'delete' => 'Delete']],
        'reports' => ['label' => 'Reports', 'actions' => ['view' => 'View, fill & run', 'submissions' => 'See submissions', 'create' => 'Build', 'edit' => 'Edit', 'delete' => 'Delete']],
        'settings' => ['label' => 'Settings', 'actions' => ['smtp' => 'Email (SMTP)']],
    ];

    /** Starting permissions suggested when a role is picked (admins always have everything). */
    public const ROLE_PRESETS = [
        'manager' => ['companies.view', 'companies.create', 'companies.edit', 'companies.delete', 'sites.view', 'sites.create', 'sites.edit', 'sites.delete', 'locations.view', 'forms.view', 'forms.submissions', 'reports.view', 'reports.submissions'],
        'staff' => ['companies.view', 'sites.view', 'forms.view', 'reports.view'],
    ];

    /** @return list<string> every valid permission key */
    public static function allPermissions(): array
    {
        $keys = [];
        foreach (self::MODULES as $module => $def) {
            foreach (array_keys($def['actions']) as $action) {
                $keys[] = "{$module}.{$action}";
            }
        }

        return $keys;
    }

    /**
     * Keeps only valid keys and makes sure any granted action also grants "view"
     * of its module (you cannot edit what you cannot open).
     *
     * @param  array<int, string>  $keys
     * @return list<string>
     */
    public static function normalizePermissions(array $keys): array
    {
        $keys = array_values(array_intersect(self::allPermissions(), $keys));

        foreach ($keys as $key) {
            [$module] = explode('.', $key);
            if (isset(self::MODULES[$module]['actions']['view']) && ! in_array("{$module}.view", $keys, true)) {
                $keys[] = "{$module}.view";
            }
        }

        return array_values(array_unique($keys));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'permissions' => 'array',
            'password' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Master admins and admins: everything is allowed. */
    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    /** The top account. Only a master admin can create, change or delete another master admin. */
    public function isMasterAdmin(): bool
    {
        return $this->role === self::ROLE_MASTER;
    }

    /** May $actor edit or delete this account? */
    public function canBeManagedBy(self $actor): bool
    {
        if ($actor->isMasterAdmin()) {
            return true;
        }

        return ! $this->isMasterAdmin() && ($actor->isAdmin() || ! $this->isAdmin());
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst((string) $this->role);
    }

    /** Admins can do everything; everyone else only what was granted to them. */
    public function hasPermission(string $key): bool
    {
        return $this->isAdmin() || in_array($key, $this->permissions ?? [], true);
    }

    /** Admins, and users who were granted at least one permission, may sign in to the panel. */
    public function hasPanelAccess(): bool
    {
        return $this->isAdmin() || ! empty($this->permissions);
    }
}
