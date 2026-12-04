<?php

namespace App\Mcp\Tools;

use App\Models\LedgerEntry;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the shared ledger that decks draw on: facts such as the vision, history or services, with their Markdown.')]
#[IsReadOnly]
class ListLedgerTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json(['entries' => LedgerEntry::orderBy('position')->orderBy('id')->get()->map->only('id', 'title', 'body')->all()]);
    }
}
