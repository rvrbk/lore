<?php

namespace App\Http\Middleware;

use App\Support\Modules;
use App\Support\NavMenu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides the pages of a module the signed-in user's workspace does not have: the address answers as if it did not exist.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $item = NavMenu::itemFor($request->route()?->getName());
        $module = $item === null ? null : Modules::forNavItem($item);

        abort_if($module !== null && ! $request->user()?->hasModule($module), 404);

        return $next($request);
    }
}
