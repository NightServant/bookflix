<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the internal harvest API (Task 8.7). The caller sends the service token as a bearer token, and nothing else counts (no query string,
 * no cookie). While the server has no token, or one too short to be safe, nothing is served at all (503), so a forgotten setting never leaves
 * the API open. The comparison takes the same time whatever the guess.
 */
final class VerifyHarvestToken
{
    /** A shorter token is refused as a setting, not compared. */
    public const MIN_LENGTH = 16;

    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('bookflix.harvest.service_token');

        if (! is_string($configured) || strlen($configured) < self::MIN_LENGTH) {
            return response()->json(['message' => __('The harvest API is not configured.')], 503);
        }

        if (! hash_equals($configured, (string) $request->bearerToken())) {
            return response()->json(['message' => __('Unauthenticated.')], 401);
        }

        return $next($request);
    }
}
