<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List invoices')]
#[Description('List invoices and credit notes, newest first, with their status and totals.')]
#[IsReadOnly]
class ListInvoicesTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $invoices = Invoice::with('client', 'creditNote', 'credits', 'journalEntry')->orderByDesc('date')->orderByDesc('id')->limit(100)->get();

        return Response::json(['invoices' => $invoices->map(Presenter::invoice(...))->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
