<?php

namespace App\Models;

use App\Models\TenantScoped\TenantUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A bearer token for the mobile API. Only the sha256 hash is stored; the
 * plain token (`{id}|{secret}`) is shown to the client once, at login.
 */
class ApiToken extends Model
{
    public const TTL_DAYS = 90;

    protected $fillable = ['tenant_id', 'tenant_user_id', 'name', 'token', 'last_used_at', 'expires_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Creates a token for a tenant user and returns it with its plain text.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(Tenant $tenant, TenantUser $user, string $name = 'mobile'): array
    {
        $secret = Str::random(48);

        $token = static::create([
            'tenant_id' => $tenant->id,
            'tenant_user_id' => $user->id,
            'name' => Str::limit($name, 100, ''),
            'token' => hash('sha256', $secret),
            'expires_at' => now()->addDays(self::TTL_DAYS),
        ]);

        return [$token, $token->id.'|'.$secret];
    }

    /** Looks a token up from the plain `{id}|{secret}` string. */
    public static function findByPlain(string $plain): ?self
    {
        if (! str_contains($plain, '|')) {
            return null;
        }

        [$id, $secret] = explode('|', $plain, 2);

        if (! ctype_digit($id) || $secret === '') {
            return null;
        }

        $token = static::with('tenant.plan')->find((int) $id);

        return $token && hash_equals($token->getRawOriginal('token'), hash('sha256', $secret)) ? $token : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
