<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The home address is the dashboard for people who are signed in and the product page for everyone else.
 * A fresh installation without any account goes straight to setting itself up.
 */
class ShowLandingToGuests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route()?->getName() !== 'dashboard' || $request->user() !== null) {
            return $next($request);
        }

        return User::exists() ? response()->view('landing') : redirect()->route('register');
    }
}
