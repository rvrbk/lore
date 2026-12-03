<?php

namespace App\Mcp\Tools\Concerns;

use Laravel\Mcp\Request;

/** The tool is neither listed nor callable unless the token belongs to an admin. */
trait AdminOnly
{
    public function shouldRegister(Request $request): bool
    {
        return $request->user()?->isAdmin() === true;
    }
}
