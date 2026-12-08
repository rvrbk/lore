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

#[Title('Issue an invoice')]
#[Description('Issue a draft: it gets the next number, is booked as unpaid income and can no longer be changed. Show the user the draft (client, lines, total, BTW treatment, date) and get their go-ahead first. It is not sent to anyone. When paid, use settle-entry-tool with its entry_id.')]
#[IsDestructive]
class IssueInvoiceTool extends Tool
{
    use AdminOnly, InvoiceInput;

    public function handle(Request $request, Invoicing $invoicing): Response
    {
        return Response::json(Presenter::invoice($invoicing->issue($this->invoice($request))));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
