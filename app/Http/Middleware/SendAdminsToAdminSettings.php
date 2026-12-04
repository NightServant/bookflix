<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An admin's settings are the admin settings page (A6, P5-R5): the reader settings page, and the old links into it, send an admin there. The
 * real protection of an admin's email is the User model's guard; this is the courtesy that shows them the page made for them.
 */
class SendAdminsToAdminSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->can('access-admin')) {
            return redirect()->route('admin.settings');
        }

        return $next($request);
    }
}
