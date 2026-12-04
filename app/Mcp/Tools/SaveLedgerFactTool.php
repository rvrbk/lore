<?php

namespace App\Mcp\Tools;

use App\Models\LedgerEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Add a ledger entry, or change one by passing its id. Every deck that uses the entry changes with it, and the old text is not kept, so read it with list-ledger-tool first.')]
class SaveLedgerFactTool extends Tool
{
    public function handle(Request $request): Response
    {
        $entry = $request->get('id') === null ? new LedgerEntry(['position' => (int) LedgerEntry::max('position') + 1]) : LedgerEntry::find($request->get('id'));
        if ($entry === null) {
            return Response::error('No ledger entry with that id.');
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200', Rule::unique('ledger_entries', 'title')->ignore($entry->id)],
            'body' => ['present', 'nullable', 'string'],
        ]);
        $entry->fill(['title' => $data['title'], 'body' => $data['body'] ?? ''])->save();

        return Response::json($entry->only('id', 'title', 'body'));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new entry.'),
            'title' => $schema->string()->required(),
            'body' => $schema->string()->description('Full Markdown; replaces the existing text.')->required(),
        ];
    }
}
