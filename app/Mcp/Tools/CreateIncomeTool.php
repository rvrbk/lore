<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\BtwTreatment;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Book income')]
#[Description('Book income. Confirm date, amount and BTW treatment with the user first: a booked entry cannot be edited, only reversed.')]
#[IsDestructive]
class CreateIncomeTool extends Tool
{
    use AdminOnly;
    use BookkeepingInput;

    public function handle(Request $request, Bookings $bookings): Response
    {
        ChartOfAccounts::ensureFor($request->user());

        $entry = $bookings->income($request->user(), [
            ...$request->all(),
            'amount' => $this->cents($request->get('amount'), 'amount'),
            'btw' => $this->cents($request->get('btw'), 'btw'),
            'foreign_rate' => $this->cents($request->get('foreign_rate'), 'foreign_rate'),
        ]);

        return Response::json(Presenter::entry($entry));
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
            'counterparty' => $schema->string()->description('Client.')->required(),
            'country' => $schema->string()->description('Two-letter country code of the client.'),
            'treatment' => $schema->string()->enum(array_column(BtwTreatment::sales(), 'value'))->description(collect(BtwTreatment::sales())->map(fn (BtwTreatment $t) => $t->value.': '.$t->label())->implode('; '))->required(),
            'amount' => $schema->string()->description('Euros excluding BTW, e.g. "1500,00".')->required(),
            'btw' => $schema->string()->description('BTW in euros as on the invoice; calculated when left out.'),
            'vat_number' => $schema->string(),
            'invoice_number' => $schema->string(),
            'category' => $schema->string()->description('Account code from list-accounts-tool.')->required(),
            'paid' => $schema->string()->enum(['bank', 'private', 'unpaid'])->required(),
            'supply' => $schema->string()->enum(array_keys(Bookings::SUPPLIES))->description('Needed for one-stop shop sales and to count distance sales to EU individuals.'),
            'foreign_rate' => $schema->string()->description('Their BTW rate in percent, for sale_oss only.'),
        ];
    }
}
