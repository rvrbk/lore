<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\InvoiceInput;
use App\Services\Bookkeeping\Invoicing;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get an invoice')]
#[Description('Get one invoice, and for a draft what is still missing before it can be issued.')]
#[IsReadOnly]
class GetInvoiceTool extends Tool
{
    use AdminOnly, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        $invoice = $this->invoice($request);

        return Response::json(Presenter::invoice($invoice) + ['missing' => $invoice->isDraft() ? $invoicing->missing($invoice) : []]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
