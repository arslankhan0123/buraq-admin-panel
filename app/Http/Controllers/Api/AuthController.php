<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Models\ApiToken;
use App\Models\TenantScoped\TenantUser;
use App\Models\TenantUserDirectory;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Mobile login. Tenant users are stored in their own tenant's database, so
 * the email is first resolved through the central directory to find which
 * tenant (database) the user belongs to.
 */
class AuthController extends Controller
{
    public function login(Request $request, TenantDatabaseManager $databases): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = Str::lower(trim($data['email']));
        $throttleKey = 'api-login|'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return $this->error('Too many attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.', 'too_many_attempts', 429);
        }

        $entry = TenantUserDirectory::with('tenant.plan')->whereRaw('lower(email) = ?', [$email])->first();
        $tenant = $entry?->tenant;
        $user = null;

        if ($tenant) {
            $databases->connect($tenant);
            $user = TenantUser::whereRaw('lower(email) = ?', [$email])->first();
        }

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($throttleKey);

            return $this->error('These credentials do not match our records.', 'invalid_credentials', 401);
        }

        if ($tenant->isSuspended()) {
            return $this->error('This workspace has been suspended. Please contact your administrator.', 'tenant_suspended', 403);
        }
        if (! $tenant->hasFeature('staff_login')) {
            return $this->error('User logins are not included in this workspace\'s plan.', 'feature_unavailable', 403);
        }
        if (! $tenant->subscriptionActive()) {
            return $this->error('This workspace\'s subscription has expired.', 'subscription_expired', 402);
        }
        if (! $user->isActive()) {
            return $this->error('Your user account is inactive.', 'user_inactive', 403);
        }

        RateLimiter::clear($throttleKey);

        [$token, $plain] = ApiToken::issue($tenant, $user, $data['device_name'] ?? 'mobile');
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'message' => 'Signed in.',
            'data' => [
                'token' => $plain,
                'token_type' => 'Bearer',
                'expires_at' => $token->expires_at?->toIso8601String(),
                'user' => new UserResource($user),
            ],
        ]);
    }

    /** Revokes the current token (or every token of this user with all_devices=true). */
    public function logout(Request $request): JsonResponse
    {
        $current = $request->attributes->get('api_token');

        if ($request->boolean('all_devices')) {
            ApiToken::where('tenant_id', $current->tenant_id)
                ->where('tenant_user_id', $current->tenant_user_id)
                ->delete();
        } else {
            $current->delete();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    protected function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}
