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

#[Description('Change a deck. Only the fields you pass change; slides, when passed, replace all of its slides, so get-deck-tool first.')]
class UpdateDeckTool extends Tool
{
    use DeckInput;

    public function handle(Request $request): Response
    {
        $deck = Deck::find($request->get('id'));
        if ($deck === null) {
            return Response::error('No deck with that id.');
        }
        $data = $request->validate(['title' => ['sometimes', 'required', 'string', 'max:200']] + $this->deckRules());

        DB::transaction(function () use ($deck, $data) {
            $deck->update(array_filter(['title' => $data['title'] ?? null, 'style' => $data['style'] ?? null]));
            if (isset($data['slides'])) {
                $this->replaceSlides($deck, $data['slides']);
            }
        });

        return $this->deckResponse($deck->refresh());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'title' => $schema->string(),
            'style' => $this->styleSchema($schema),
            'slides' => $this->slidesSchema($schema),
        ];
    }
}
