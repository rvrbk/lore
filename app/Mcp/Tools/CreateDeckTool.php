<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\DeckInput;
use App\Models\Deck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create a deck. A slide shows its ledger entry first, then its own Markdown. On cards, steps, columns and gallery slides each ### heading starts a new box.')]
class CreateDeckTool extends Tool
{
    use DeckInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200']] + $this->deckRules());

        $deck = DB::transaction(function () use ($request, $data) {
            $deck = Deck::create(['title' => $data['title'], 'style' => $data['style'] ?? 'verbeek-ug', 'created_by' => $request->user()->id]);
            $this->replaceSlides($deck, $data['slides'] ?? []);

            return $deck;
        });

        return $this->deckResponse($deck);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'style' => $this->styleSchema($schema),
            'slides' => $this->slidesSchema($schema),
        ];
    }
}
