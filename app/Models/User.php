<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Every person who can sign in: the master admin seeded at install time and the users
 * created from the panel. The role is a label; what a user may do is their own list of permissions.
 */
#[Fillable(['name', 'email', 'phone', 'role', 'status', 'permissions', 'data_scope', 'shift_weeks', 'created_by', 'password', 'email_verified_at', 'last_login_at'])]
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
        'users' => ['label' => 'Users', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete', 'profile' => 'Employee profile', 'payroll' => 'Profile: bank details', 'hr' => 'Profile: office use (HR)']],
        'companies' => ['label' => 'Companies', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'sites' => ['label' => 'Sites', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'runsheets' => ['label' => 'Runsheets', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'crews' => ['label' => 'Crews', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'attendance' => ['label' => 'Attendance', 'actions' => ['view' => 'View', 'edit' => 'Adjust hours', 'delete' => 'Delete']],
        'shifts' => ['label' => 'Shifts', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'locations' => ['label' => 'Live locations', 'actions' => ['view' => 'View']],
        'forms' => ['label' => 'Forms', 'actions' => ['view' => 'View', 'fill' => 'Fill in', 'submissions' => 'See submissions', 'create' => 'Build', 'edit' => 'Edit', 'delete' => 'Delete']],
        'reports' => ['label' => 'Reports', 'actions' => ['view' => 'View', 'fill' => 'Fill & run', 'submissions' => 'See submissions', 'create' => 'Build', 'edit' => 'Edit', 'delete' => 'Delete']],
        'roles' => ['label' => 'Roles', 'actions' => ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete']],
        'settings' => ['label' => 'Settings', 'actions' => ['company' => 'Company details', 'smtp' => 'Email (SMTP)', 'maintenance' => 'Maintenance commands', 'hr' => 'HR documents (policies, tax forms)', 'profile_api' => 'Profile API (what the app shows)']],
    ];

    /**
     * Modules whose data can be limited to "own" records, and what "own" means there.
     * Everyone gets "all" unless it is set to "own" on the user.
     *
     * @var array<string, array{all: string, own: string}>
     */
    public const DATA_SCOPES = [
        'users' => ['all' => 'All users', 'own' => 'Only users I added (and myself)'],
        'companies' => ['all' => 'All companies', 'own' => 'Only companies I added'],
        'sites' => ['all' => 'All sites', 'own' => 'Only sites I added'],
        'runsheets' => ['all' => 'All runsheets', 'own' => 'Only runsheets I added'],
        'crews' => ['all' => 'All crews', 'own' => 'Only crews I added'],
        'attendance' => ['all' => 'Everyone\'s attendance', 'own' => 'Only my own attendance'],
        'shifts' => ['all' => 'All shifts', 'own' => 'Only shifts I added'],
        'locations' => ['all' => 'Everyone\'s location', 'own' => 'Only my own location'],
        'forms' => ['all' => 'All answers', 'own' => 'Only answers I submitted'],
        'reports' => ['all' => 'All answers', 'own' => 'Only answers I submitted'],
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

        // The bank and office tabs live on the employee profile page.
        if (array_intersect(['users.payroll', 'users.hr'], $keys) && ! in_array('users.profile', $keys, true)) {
            $keys[] = 'users.profile';
        }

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
            'data_scope' => 'array',
            'shift_weeks' => 'array',
            'password' => 'hashed',
        ];
    }

    /** The employee number shown to people, e.g. EMP-0042. */
    public function employeeCode(): string
    {
        return 'EMP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function employeeProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function certificates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeCertificate::class);
    }

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeItem::class);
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

    /**
     * How many weeks before / after the current week this user may manage shifts in.
     * 0 means not at all, null means no limit. Master admins have no limit.
     *
     * @return array{prev: int|null, next: int|null}
     */
    public function shiftWeeks(): array
    {
        $out = ['prev' => null, 'next' => null];
        if ($this->isMasterAdmin()) {
            return $out;
        }
        foreach (['prev', 'next'] as $k) {
            $v = $this->shift_weeks[$k] ?? null;
            $out[$k] = is_numeric($v) ? max(0, (int) $v) : null;
        }

        return $out;
    }

    /** "all" (default) or "own": whose data this user sees in a module. Master admins always see all. */
    public function dataScope(string $module): string
    {
        if ($this->isMasterAdmin()) {
            return 'all';
        }

        return ($this->data_scope[$module] ?? 'all') === 'own' ? 'own' : 'all';
    }

    public function ownsOnly(string $module): bool
    {
        return $this->dataScope($module) === 'own';
    }

    /** Limits a query on a module's table to what this user may see. */
    public function limit(Builder $query, string $module): Builder
    {
        if (! $this->ownsOnly($module)) {
            return $query;
        }

        return match ($module) {
            'users' => $query->where(fn ($q) => $q->where('users.id', $this->id)->orWhere('users.created_by', $this->id)),
            'attendance' => $query->where($query->getModel()->getTable().'.user_id', $this->id),
            default => $query->where($query->getModel()->getTable().'.created_by', $this->id),
        };
    }

    /** Whether one record is within this user's data scope for a module. */
    public function canSee(string $module, Model $record): bool
    {
        if (! $this->ownsOnly($module)) {
            return true;
        }

        return match ($module) {
            'users' => $record->getKey() === $this->id || $record->created_by === $this->id,
            'attendance' => (int) $record->user_id === $this->id,
            default => $record->created_by === $this->id,
        };
    }

    /** @return list<string> every permission this user has (all of them for a master admin) */
    /** The crew this user belongs to (a user is in one crew at most). */
    public function crew(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Crew::class, 'crew_user');
    }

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
