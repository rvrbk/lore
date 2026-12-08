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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Credit an invoice')]
#[Description('Credit an issued, unpaid invoice: reverses its booking and issues a numbered credit note dated today. Confirm with the user first.')]
#[IsDestructive]
class CreditInvoiceTool extends Tool
{
    use AdminOnly, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        return Response::json(Presenter::invoice($invoicing->credit($this->invoice($request))));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
