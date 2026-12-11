<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses everyone who may not use the restricted modules (see User::hasRestrictedAccess()). */
class EnsureRestrictedAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->hasRestrictedAccess() === true, 403);

        return $next($request);
    }
}
