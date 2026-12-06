<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\DropCookiesFromSharedCache;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureEmailIsVerifiedWhenSignedIn;
use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\EnsureReaderAccount;
use App\Http\Middleware\RequirePassword;
use App\Http\Middleware\SetContentSecurityPolicy;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\VerifyHarvestToken;
use App\Support\SecurityLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The internal harvest API (Task 8.7): no session or cookies, throttled first so a wrong token is throttled too, then the service token.
        then: function (): void {
            Route::middleware(['api', 'throttle:60,1', 'harvest.token'])->prefix('internal/harvest')->name('internal.harvest.')->group(base_path('routes/internal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);
        $middleware->append(SetSecurityHeaders::class);
        // First in the group, so it runs after the session and CSRF middleware have set their cookies (a public cover sends none).
        $middleware->prependToGroup('web', DropCookiesFromSharedCache::class);
        $middleware->appendToGroup('web', EnsureAccountIsActive::class);
        $middleware->appendToGroup('web', SetContentSecurityPolicy::class);
        $middleware->alias(['onboarded' => EnsureOnboarded::class, 'reader' => EnsureReaderAccount::class, 'verified.signed-in' => EnsureEmailIsVerifiedWhenSignedIn::class, 'password.confirm' => RequirePassword::class, 'harvest.token' => VerifyHarvestToken::class]);
        // The proxies come from TRUSTED_PROXIES (config/trustedproxy.php). Only the client address, scheme and port are believed from a trusted proxy: X-Forwarded-Host is
        // not, because the reset and verification mails build their links from the request's host, so a client-supplied one would poison them.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homePath());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Log 429s and 403s to the security log, then return null so the normal rendering carries on. Render callbacks run after the framework has turned an
        // AuthorizationException into a 403 HttpException, so `Gate::authorize`, `can:` and `abort(403)` (Livewire updates included) all arrive here.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request): ?Response {
            match ($e->getStatusCode()) {
                429 => SecurityLog::tooManyRequests($request),
                403 => SecurityLog::forbidden($request),
                default => null,
            };

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('internal/*') || $request->expectsJson(),
        );
    })->create();
