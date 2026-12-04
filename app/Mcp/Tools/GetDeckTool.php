<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\DeckInput;
use App\Models\Deck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get one deck with its slides in order, and the link where it is edited, presented and exported.')]
#[IsReadOnly]
class GetDeckTool extends Tool
{
    use DeckInput;

    public function handle(Request $request): Response
    {
        $deck = Deck::find($request->get('id'));

        return $deck === null ? Response::error('No deck with that id.') : $this->deckResponse($deck);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }
}
