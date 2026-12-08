<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\JournalEntry;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\EntryForm;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Update a bookkeeping entry')]
#[Description('Edit a booked entry. Only pass what changes. The old entry is reversed and a new one booked (new id), with the receipts carried over. Show the user the change and get a yes first.')]
#[IsDestructive]
class UpdateEntryTool extends Tool
{
    use AdminOnly;

    private const TEXT = ['date', 'description', 'counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'supply', 'foreign_rate', 'amount', 'btw', 'category', 'paid'];

    public function handle(Request $request, Bookings $bookings, EntryForm $form): Response
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            ...array_fill_keys(self::TEXT, ['nullable', 'string', 'max:200']),
            'rate' => ['nullable', 'integer'],
            'lines' => ['nullable', 'array', 'min:2', 'max:40'],
            'lines.*' => ['array'],
            'lines.*.account' => ['required', 'string', 'max:10'],
            'lines.*.debit' => ['nullable', 'string'],
            'lines.*.credit' => ['nullable', 'string'],
        ]);
        $entry = JournalEntry::find($data['id']);

        if ($entry === null) {
            return Response::error('No entry with that id.');
        }

        $input = [...$form->values($entry), ...array_diff_key($data, ['id' => true])];

        // A BTW amount typed for the old figures does not fit new ones.
        if (! isset($data['btw']) && array_intersect_key($data, array_flip(['amount', 'treatment', 'rate', 'foreign_rate'])) !== []) {
            $input['btw'] = null;
        }

        $new = $bookings->replace($entry, null, fn () => $form->book($request->user(), $form->type($entry), $input));

        return Response::json(Presenter::entry($new));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            ...array_combine(self::TEXT, array_map(fn () => $schema->string(), self::TEXT)),
            'rate' => $schema->integer()->enum([21, 9])->description('Purchases only.'),
            'lines' => $schema->array()->items($schema->object([
                'account' => $schema->string()->required(),
                'debit' => $schema->string(),
                'credit' => $schema->string(),
            ]))->description('Journal entries only: all lines of the new version.'),
        ];
    }
}
