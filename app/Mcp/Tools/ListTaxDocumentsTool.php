<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\TaxDocument;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List tax documents')]
#[Description('The filings kept under Finance > Taxes, newest year and quarter first, optionally for one year. Check it before adding a document, so the same one is not filed twice.')]
#[IsReadOnly]
class ListTaxDocumentsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2200']]);

        $documents = TaxDocument::query()
            ->when($data['year'] ?? null, fn ($query, int $year) => $query->where('year', $year))
            ->orderByDesc('year')->orderByDesc('quarter')->orderBy('kind')->orderBy('id')->get();

        return Response::json(['documents' => $documents->map(fn (TaxDocument $document): array => [
            'id' => $document->id,
            'kind' => $document->kind,
            'year' => $document->year,
            'quarter' => $document->quarter,
            'filename' => $document->original_name,
            'added_at' => $document->created_at->toIso8601String(),
        ])->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer(),
        ];
    }
}
