<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Invoice;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\BtwTreatment;
use App\Support\PdfStyle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

/** The draft invoice fields shared by the create and update tools. Needs BookkeepingInput and HoursInput. */
trait InvoiceInput
{
    /**
     * The given arguments as the invoicing rules take them: a client id and amounts in hundredths.
     *
     * @return array<string, mixed>
     */
    private function invoiceData(Request $request): array
    {
        $data = $request->validate([
            'client' => ['sometimes'], 'brand' => ['sometimes', 'string'], 'date' => ['sometimes', 'string'], 'supplied_on' => ['sometimes', 'string'],
            'due_on' => ['sometimes', 'string'], 'treatment' => ['sometimes', 'string'], 'reverse_charged' => ['sometimes', 'boolean'],
            'supply' => ['sometimes', 'nullable', 'string'], 'foreign_rate' => ['sometimes', 'nullable'], 'category' => ['sometimes', 'string'],
            'reference' => ['sometimes', 'nullable', 'string'], 'notes' => ['sometimes', 'nullable', 'string'],
            'currency' => ['sometimes', 'nullable', 'string'],
            'lines' => ['sometimes', 'array', 'max:60'], 'lines.*' => ['array'],
        ]);

        if (array_key_exists('client', $data)) {
            $data['client_id'] = $this->client($data['client'])->id;
            unset($data['client']);
        }

        if (array_key_exists('foreign_rate', $data)) {
            $data['foreign_rate'] = $this->cents($data['foreign_rate'], 'foreign_rate');
        }

        if (array_key_exists('lines', $data)) {
            $data['lines'] = array_map(fn (array $line): array => [
                'description' => $line['description'] ?? null,
                'quantity' => $this->cents($line['quantity'] ?? '1', 'lines'),
                'unit_price' => $this->cents($line['unit_price'] ?? null, 'lines'),
            ], array_values($data['lines']));
        }

        return $data;
    }

    private function invoice(Request $request): Invoice
    {
        $id = $request->validate(['id' => ['required', 'integer']])['id'];

        return Invoice::find($id) ?? throw ValidationException::withMessages(['id' => 'No invoice with that id.']);
    }

    /**
     * @return array<string, Type>
     */
    private function invoiceSchema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Client name or id from list-clients-tool.'),
            'brand' => $schema->string()->enum(array_column(PdfStyle::cases(), 'value'))->description('The PDF template.'),
            'date' => $schema->string()->description('Invoice date, YYYY-MM-DD.'),
            'supplied_on' => $schema->string()->description('Date of supply, YYYY-MM-DD.'),
            'due_on' => $schema->string()->description('Due date, YYYY-MM-DD.'),
            'treatment' => $schema->string()->enum(array_column(BtwTreatment::sales(), 'value'))->description(collect(BtwTreatment::sales())->map(fn (BtwTreatment $t) => $t->value.': '.$t->label())->implode('; ')),
            'reverse_charged' => $schema->boolean()->description('For sale_nl_zero only: BTW is reverse charged.'),
            'supply' => $schema->string()->enum(array_keys(Bookings::SUPPLIES))->description('Needed for sale_oss.'),
            'foreign_rate' => $schema->string()->description('Their BTW rate in percent, for sale_oss only.'),
            'category' => $schema->string()->description('Income account code from list-accounts-tool.'),
            'reference' => $schema->string()->description('The client\'s own reference.'),
            'notes' => $schema->string()->description('Printed on the invoice.'),
            'currency' => $schema->string()->enum(array_keys(Invoice::CURRENCIES))->description('What the client is billed in. Left out on a new invoice: EUR for clients in a country that has the euro, USD for others. Prices are always given in euros.'),
            'lines' => $schema->array()->items($schema->object([
                'description' => $schema->string()->required(),
                'quantity' => $schema->string()->description('e.g. "1,50"; 1 when left out.'),
                'unit_price' => $schema->string()->description('Euros excluding BTW, e.g. "85,00".')->required(),
            ])),
        ];
    }
}
