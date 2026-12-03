<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Authenticates a mobile API request from its bearer token. */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::findByPlain($plain) : null;

        if (! $token || $token->isExpired() || ! $token->user) {
            return $this->deny('Unauthenticated. Please sign in again.', 'unauthenticated', 401);
        }

        $user = $token->user;

        if (! $user->isActive()) {
            return $this->deny('Your user account is inactive.', 'user_inactive', 403);
        }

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
