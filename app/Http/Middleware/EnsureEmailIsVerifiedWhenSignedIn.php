<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's `verified` check for a route guests may also use (the reader, P7-R13): a guest passes, and a signed-in account gets exactly what
 * `verified` gives it (sent to the verification notice, or 403 for JSON), so opening the reader to guests opens nothing to an unverified account.
 */
class EnsureEmailIsVerifiedWhenSignedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        return app(EnsureEmailIsVerified::class)->handle($request, $next);
    }
}
