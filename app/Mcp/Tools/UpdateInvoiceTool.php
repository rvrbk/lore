<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Mcp\Tools\Concerns\InvoiceInput;
use App\Services\Bookkeeping\Invoicing;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Update a draft invoice')]
#[Description('Change a draft invoice; only the given fields change, and lines replace all lines. An issued invoice cannot be changed.')]
#[IsDestructive]
class UpdateInvoiceTool extends Tool
{
    use AdminOnly, BookkeepingInput, HoursInput, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        $invoice = $this->invoice($request);
        $current = $invoice->only(['client_id', 'treatment', 'reverse_charged', 'supply', 'foreign_rate', 'category', 'reference', 'notes', 'currency', 'lines', 'hours_fingerprint']) + [
            'brand' => $invoice->brand->value,
            'date' => $invoice->date->toDateString(),
            'supplied_on' => $invoice->supplied_on->toDateString(),
            'due_on' => $invoice->due_on->toDateString(),
            'hours_until' => $invoice->hours_until?->toDateString(),
        ];
        $invoice = $invoicing->save($request->user(), $this->invoiceData($request) + $current, $invoice);

        return Response::json(Presenter::invoice($invoice) + ['missing' => $invoicing->missing($invoice)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()] + $this->invoiceSchema($schema);
    }
}
