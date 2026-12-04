<?php

namespace App\Mcp\Tools;

use App\Models\Deck;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the decks with their style and number of slides.')]
#[IsReadOnly]
class ListDecksTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json(['decks' => Deck::withCount('slides')->orderBy('title')->get()->map(fn (Deck $deck) => [
            'id' => $deck->id,
            'title' => $deck->title,
            'style' => $deck->style->value,
            'slides' => $deck->slides_count,
        ])->all()]);
    }
}
