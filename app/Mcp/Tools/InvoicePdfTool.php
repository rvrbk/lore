<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\InvoiceInput;
use App\Support\PdfStyle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Download an invoice PDF')]
#[Description('Get a single-use link, valid for 10 minutes, to download an invoice or credit note as a PDF.')]
#[IsReadOnly]
class InvoicePdfTool extends Tool
{
    use AdminOnly, InvoiceInput;

    private const MINUTES = 10;

    public function handle(Request $request): Response
    {
        $invoice = $this->invoice($request);
        $brand = $request->validate(['brand' => ['nullable', Rule::enum(PdfStyle::class)]])['brand'] ?? null;

        $url = url(URL::temporarySignedRoute('api.bookkeeping.invoice', now()->addMinutes(self::MINUTES), array_filter([
            'user' => $request->user()->id, 'invoice' => $invoice->id, 'brand' => $brand, 'nonce' => Str::random(32),
        ]), absolute: false));

        return Response::json(['download_url' => $url, 'expires_in_minutes' => self::MINUTES, 'example' => "curl --fail-with-body -OJ '{$url}'"]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'brand' => $schema->string()->enum(array_column(PdfStyle::cases(), 'value'))->description('Another template than the invoice\'s own.'),
        ];
    }
}
