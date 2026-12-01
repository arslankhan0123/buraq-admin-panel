<?php

namespace App\Models\TenantScoped;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A user created by a tenant, stored in the tenant's database.
 */
class TenantUser extends Authenticatable
{
    use Notifiable;

    protected $connection = 'tenant';

    protected $table = 'users';

    public const ROLES = [
        'admin' => 'Admin',
        'manager' => 'Manager',
        'staff' => 'Staff',
    ];

    protected $fillable = ['name', 'email', 'phone', 'role', 'status', 'password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
