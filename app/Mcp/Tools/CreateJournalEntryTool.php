<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Ledger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Book a journal entry')]
#[Description('Book a free journal entry: opening balances, transfers, private money, tax payments, depreciation. Debit and credit must be equal. Confirm the lines with the user first.')]
#[IsDestructive]
class CreateJournalEntryTool extends Tool
{
    use AdminOnly;
    use BookkeepingInput;

    public function handle(Request $request, Ledger $ledger): Response
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'request_key' => ['nullable', 'string', 'max:64'],
            'lines' => ['required', 'array', 'min:2', 'max:40'],
            'lines.*.account' => ['required', 'string', 'max:10'],
            'lines.*.debit' => ['nullable', 'string'],
            'lines.*.credit' => ['nullable', 'string'],
        ]);
        ChartOfAccounts::ensureFor($request->user());

        $lines = array_map(fn (array $line): array => [
            'account' => $line['account'],
            'debit' => $this->cents($line['debit'] ?? null, 'lines') ?? 0,
            'credit' => $this->cents($line['credit'] ?? null, 'lines') ?? 0,
        ], array_values($data['lines']));

        return Response::json(Presenter::entry($ledger->post($request->user(), collect($data)->except('lines')->all(), $lines)));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request_key' => $schema->string()->description('Any unique text for this booking; sending it again returns the first entry instead of booking twice.'),
            'date' => $schema->string()->description('YYYY-MM-DD.')->required(),
            'description' => $schema->string()->required(),
            'lines' => $schema->array()->items($schema->object([
                'account' => $schema->string()->description('Account code.')->required(),
                'debit' => $schema->string()->description('Euros, e.g. "100,00".'),
                'credit' => $schema->string(),
            ]))->required(),
        ];
    }
}
