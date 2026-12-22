<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Every person who can sign in: the master admin seeded at install time and the users
 * created from the panel. The role is a label; what a user may do is their own list of permissions.
 */
#[Fillable(['name', 'email', 'phone', 'role', 'status', 'permissions', 'password', 'email_verified_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_MASTER = Role::MASTER;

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
        'roles' => ['label' => 'Roles', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'settings' => ['label' => 'Settings', 'actions' => ['smtp' => 'Email (SMTP)', 'maintenance' => 'Maintenance commands']],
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

    /** The role record (the label shown for this user). */
    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'slug');
    }

    /** The top account: full access, and the only one that can manage other master admins. */
    public function isMasterAdmin(): bool
    {
        return $this->role === Role::MASTER;
    }

    /** @return list<string> every permission this user has (all of them for a master admin) */
    public function permissionKeys(): array
    {
        if ($this->isMasterAdmin()) {
            return self::allPermissions();
        }

        return array_values(array_intersect(self::allPermissions(), $this->permissions ?? []));
    }

    /** Master admins can do everything; everyone else only what was ticked for them. */
    public function hasPermission(string $key): bool
    {
        return $this->isMasterAdmin() || in_array($key, $this->permissionKeys(), true);
    }

    /** Master admins, and users who were given at least one permission, may sign in to the panel. */
    public function hasPanelAccess(): bool
    {
        return $this->isMasterAdmin() || $this->permissionKeys() !== [];
    }

    /** May $actor edit or delete this account? Never an account that can do more than the actor. */
    public function canBeManagedBy(self $actor): bool
    {
        if ($actor->isMasterAdmin()) {
            return true;
        }

        return ! $this->isMasterAdmin() && array_diff($this->permissionKeys(), $actor->permissionKeys()) === [];
    }

    /**
     * The roles this user may give to somebody. The role is only a label, so everything but the
     * master admin role; only a master admin can hand out that one.
     *
     * @return array<string, string> slug => name
     */
    public function assignableRoles(): array
    {
        return Role::query()
            ->when(! $this->isMasterAdmin(), fn ($q) => $q->where('slug', '!=', Role::MASTER))
            ->orderByDesc('is_system')->orderBy('name')->pluck('name', 'slug')->all();
    }

    public function roleLabel(): string
    {
        return $this->roleRecord?->name ?? ($this->isMasterAdmin() ? 'Master admin' : ucfirst(str_replace('_', ' ', (string) $this->role)));
    }
}
