<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Space;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List spaces')]
#[Description('List the wiki spaces with their slugs and page counts. Pages are created inside a space, addressed by its slug.')]
#[IsReadOnly]
class ListSpacesTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json(['spaces' => Space::withCount('pages')->orderBy('name')->get()->map(fn (Space $space) => Presenter::space($space) + ['pages' => $space->pages_count])->all()]);
    }
}
