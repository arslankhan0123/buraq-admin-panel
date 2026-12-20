<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedirectIfSignedIn;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'signed.out' => RedirectIfSignedIn::class,
            'api.token' => AuthenticateApiToken::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Every API error uses the same shape: { status: "Error", message, code?, errors? }
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return match (true) {
                $e instanceof \Illuminate\Validation\ValidationException => ApiResponse::error(
                    collect($e->errors())->flatten()->first() ?? 'The given data was invalid.', 'validation_failed', 422, $e->errors()),
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException,
                $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException => ApiResponse::error('Not found.', 'not_found', 404),
                $e instanceof \Illuminate\Auth\AuthenticationException => ApiResponse::error('Unauthenticated. Please sign in again.', 'unauthenticated', 401),
                $e instanceof \Illuminate\Auth\Access\AuthorizationException => ApiResponse::error($e->getMessage() ?: 'You do not have permission to do this.', 'forbidden', 403),
                $e instanceof \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException => ApiResponse::error('Too many requests. Please slow down.', 'too_many_requests', 429),
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => ApiResponse::error(
                    $e->getMessage() ?: 'Request failed.', $e->getStatusCode() === 403 ? 'forbidden' : 'error', $e->getStatusCode()),
                default => config('app.debug') ? null : ApiResponse::error('Something went wrong on the server.', 'server_error', 500),
            };
        });
    })->create();
