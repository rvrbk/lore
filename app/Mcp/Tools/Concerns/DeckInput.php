<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Deck;
use App\Models\DeckSlide;
use App\Support\PdfStyle;
use App\Support\SlideRenderer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Response;

trait DeckInput
{
    /** @return array<string, array<int, mixed>> */
    private function deckRules(): array
    {
        return [
            'style' => ['sometimes', 'required', Rule::enum(PdfStyle::class)],
            'slides' => ['sometimes', 'array', 'max:100'],
            'slides.*.layout' => ['required', Rule::in(SlideRenderer::LAYOUTS)],
            'slides.*.entry_id' => ['nullable', 'integer', 'exists:ledger_entries,id'],
            'slides.*.body' => ['nullable', 'string'],
        ];
    }

    /** @param  array<int, array{layout: string, entry_id?: int|null, body?: string|null}>  $slides */
    private function replaceSlides(Deck $deck, array $slides): void
    {
        $deck->slides()->delete();
        foreach (array_values($slides) as $index => $slide) {
            $deck->slides()->create([
                'position' => $index + 1,
                'layout' => $slide['layout'],
                'ledger_entry_id' => $slide['entry_id'] ?? null,
                'body' => $slide['body'] ?? null,
            ]);
        }
    }

    private function deckResponse(Deck $deck): Response
    {
        return Response::json([
            'id' => $deck->id,
            'title' => $deck->title,
            'style' => $deck->style->value,
            'edit_url' => route('decks.edit', $deck),
            'slides' => $deck->slides()->get()->map(fn (DeckSlide $slide) => [
                'layout' => $slide->layout,
                'entry_id' => $slide->ledger_entry_id,
                'body' => $slide->body,
            ])->all(),
        ]);
    }

    private function styleSchema(JsonSchema $schema): Type
    {
        return $schema->string()->enum(array_column(PdfStyle::cases(), 'value'));
    }

    private function slidesSchema(JsonSchema $schema): Type
    {
        return $schema->array()->items($schema->object([
            'layout' => $schema->string()->enum(SlideRenderer::LAYOUTS)->required(),
            'entry_id' => $schema->integer()->nullable()->description('Ledger entry to show, from list-ledger-tool.'),
            'body' => $schema->string()->nullable()->description("The slide's own Markdown."),
        ]));
    }
}
