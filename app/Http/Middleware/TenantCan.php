<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantCan
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        abort_unless($this->context->can($ability), 403, 'You do not have permission to do this.');

        return $next($request);
    }
}
