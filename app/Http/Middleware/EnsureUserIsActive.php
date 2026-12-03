<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs a user out of the panel when their account is inactive or no longer has panel access. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        $error = match (true) {
            ! $user => null,
            ! $user->isActive() => 'Your account is inactive.',
            ! $user->hasPanelAccess() => 'This account has no access to the admin panel.',
            default => null,
        };

        if ($error) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $error]);
        }

        return $next($request);
    }
}
