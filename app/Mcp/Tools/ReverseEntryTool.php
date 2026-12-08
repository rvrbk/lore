<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\JournalEntry;
use App\Services\Bookkeeping\Bookings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Reverse an entry')]
#[Description('Delete an entry (or undo a payment): its reversal is booked and both are hidden from the list; nothing is removed from the records. Look it up and confirm with the user first.')]
#[IsDestructive]
class ReverseEntryTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, Bookings $bookings): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $entry = JournalEntry::find($data['id']);

        return $entry ? Response::json(Presenter::entry($bookings->reverse($entry))) : Response::error('No entry with that id.');
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }
}
