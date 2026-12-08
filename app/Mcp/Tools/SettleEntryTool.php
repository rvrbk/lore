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

#[Title('Mark an entry as paid')]
#[Description('Mark an unpaid income or expense entry as paid, which books the payment. Confirm the date and how it was paid with the user first.')]
#[IsDestructive]
class SettleEntryTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, Bookings $bookings): Response
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'date' => ['required', 'string'],
            'paid' => ['required', 'string'],
        ]);
        $entry = JournalEntry::find($data['id']);

        return $entry
            ? Response::json(Presenter::entry($bookings->settle($entry, $data['date'], $data['paid'])))
            : Response::error('No entry with that id.');
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The unpaid entry.')->required(),
            'date' => $schema->string()->description('Payment date, YYYY-MM-DD.')->required(),
            'paid' => $schema->string()->enum(['bank', 'private'])->required(),
        ];
    }
}
