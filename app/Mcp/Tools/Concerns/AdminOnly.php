<?php

namespace App\Mcp\Tools\Concerns;

use Laravel\Mcp\Request;

/** The tool is neither listed nor callable unless the token's user may use the restricted modules (see User::hasRestrictedAccess()). */
trait AdminOnly
{
    public function shouldRegister(Request $request): bool
    {
        return $request->user()?->hasRestrictedAccess() === true;
    }
}
