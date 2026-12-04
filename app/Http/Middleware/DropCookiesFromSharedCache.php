<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A response a shared cache may keep (`public` with `s-maxage`: a public cover, P6-R22) carries no cookie. Vercel's CDN will not keep a
 * response that sets one, and a cache that did would hand one visitor's session cookie to the next. First in the web group, so it sees
 * the response after the session and CSRF middleware have added theirs. Any other response is left alone.
 */
class DropCookiesFromSharedCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->headers->hasCacheControlDirective('public') && $response->headers->hasCacheControlDirective('s-maxage')) {
            $response->headers->remove('Set-Cookie');
        }

        return $response;
    }
}
