<?php

namespace App\Mcp\Servers;

use App\Support\Modules;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;

/**
 * One server for every workspace: the tools it lists and the instructions it gives depend on the modules of the workspace
 * of whoever is connected (see Modules), so a tool a workspace does not have is neither listed nor callable.
 */
#[Name('Lore')]
#[Version('1.0.0')]
class LoreServer extends Server
{
    /** Every tool on one page: not every client follows the cursor to the next. */
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    public function createContext(): ServerContext
    {
        $workspace = Auth::user()?->workspace;

        $this->tools = Modules::toolsFor($workspace);
        $this->instructions = Modules::instructionsFor($workspace);

        return parent::createContext();
    }
}
