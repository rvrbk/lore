<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\InvoiceInput;
use App\Services\Bookkeeping\Invoicing;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Delete a draft invoice. This is permanent: confirm with the user first. An issued invoice cannot be deleted, only credited.')]
class DeleteInvoiceTool extends Tool
{
    use AdminOnly, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        $invoicing->delete($this->invoice($request));

        return Response::json(['deleted' => true]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
