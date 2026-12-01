<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\TenantScoped\TenantUser;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantDatabaseManager;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a mobile API request from its bearer token.
 *
 * The token carries the tenant, so the "tenant" database connection is
 * pointed at that tenant's database and nothing else. A user can therefore
 * never read or write another tenant's data.
 */
class AuthenticateApiToken
{
    public function __construct(
        protected TenantDatabaseManager $manager,
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::findByPlain($plain) : null;

        if (! $token || $token->isExpired() || ! $token->tenant) {
            return $this->deny('Unauthenticated. Please sign in again.', 'unauthenticated', 401);
        }

        $tenant = $token->tenant;

        if ($tenant->isSuspended()) {
            return $this->deny('This workspace has been suspended. Please contact your administrator.', 'tenant_suspended', 403);
        }

        $this->manager->connect($tenant);

        $user = TenantUser::find($token->tenant_user_id);

        if (! $user) {
            $token->delete();

            return $this->deny('Unauthenticated. Please sign in again.', 'unauthenticated', 401);
        }

        if (! $user->isActive()) {
            return $this->deny('Your user account is inactive.', 'user_inactive', 403);
        }

        if (! $tenant->hasFeature('staff_login')) {
            return $this->deny('User logins are not included in this workspace\'s plan.', 'feature_unavailable', 403);
        }

        if (! $tenant->subscriptionActive()) {
            return $this->deny('This workspace\'s subscription has expired.', 'subscription_expired', 402);
        }

        $this->context->tenant = $tenant;
        $this->context->actor = $user;

        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_token', $token);

        // Avoid a write on every request.
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }

    protected function deny(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}
