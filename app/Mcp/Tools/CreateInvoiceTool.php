<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Mcp\Tools\Concerns\InvoiceInput;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Invoicing;
use App\Support\PdfStyle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Draft an invoice')]
#[Description('Draft an invoice. Nothing is numbered or booked until issue-invoice-tool. Give lines, or hours_until to take the client\'s unbilled hours. Use only amounts the user stated or logged.')]
#[IsDestructive]
class CreateInvoiceTool extends Tool
{
    use AdminOnly, BookkeepingInput, HoursInput, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        $user = $request->user();
        ChartOfAccounts::ensureFor($user);
        $data = $this->invoiceData($request);
        $until = $request->validate(['hours_until' => ['nullable', 'string']])['hours_until'] ?? null;
        $hours = [];

        if ($until !== null) {
            if (array_key_exists('lines', $data)) {
                return Response::error('Give lines or hours_until, not both.');
            }

            $hours = $invoicing->fromHours($this->client($request->get('client')), $until);

            if ($hours === []) {
                return Response::error('That client has no unbilled hours up to that date.');
            }
        }

        $date = $data['date'] ?? today()->toDateString();
        $invoice = $invoicing->save($user, $data + $hours + [
            'date' => $date,
            'supplied_on' => $date,
            'due_on' => Carbon::parse(strtotime($date) ? $date : 'today')->addDays(14)->toDateString(),
            'brand' => PdfStyle::VerbeekUg->value,
            'category' => '8000',
        ]);

        return Response::json(Presenter::invoice($invoice) + ['missing' => $invoicing->missing($invoice)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->invoiceSchema($schema) + [
            'hours_until' => $schema->string()->description('Fill the lines from the client\'s unbilled hours up to and including this date, YYYY-MM-DD.'),
        ];
    }
}
