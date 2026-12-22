<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A role is a label for a user (Admin, Supervisor, ...), made in the panel under Roles.
 * What a user may do is set on the user itself (Users -> Permissions). The only role that exists from
 * the start is the system role "master_admin": it can do everything and cannot be changed or deleted.
 */
class Role extends Model
{
    public const MASTER = 'master_admin';

    protected $fillable = ['slug', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** The master admin role (created when missing). */
    public static function master(): self
    {
        return static::firstOrCreate(
            ['slug' => self::MASTER],
            ['name' => 'Master admin', 'description' => 'Full access to everything. Cannot be changed or deleted.', 'is_system' => true],
        );
    }

    /** @return array<string, string> slug => name, master admin first */
    public static function options(): array
    {
        return static::query()->orderByDesc('is_system')->orderBy('name')->pluck('name', 'slug')->all();
    }

    /** A free slug for a new role, made from its name. */
    public static function slugFor(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'role', 40, '');
        $slug = $base;
        for ($n = 2; static::where('slug', $slug)->exists() || $slug === self::MASTER; $n++) {
            $slug = "{$base}_{$n}";
        }

        return $slug;
    }

    public function isMaster(): bool
    {
        return $this->slug === self::MASTER;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'slug');
    }
}
