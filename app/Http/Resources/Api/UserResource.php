<?php

namespace App\Http\Resources\Api;

use App\Models\TenantScoped\TenantUser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TenantUser */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tenant = app('currentTenant');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'role_label' => TenantUser::ROLES[$this->role] ?? ucfirst($this->role),
            'status' => $this->status,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ] : null,
        ];
    }
}
