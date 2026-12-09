<?php

namespace App\Mcp\Tools;

use App\Models\CalendarSource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List calendar feeds')]
#[Description('List the ICS calendar feeds shown in the dashboard agenda, by name. Check it before adding a feed so the same one is not added twice.')]
#[IsReadOnly]
class ListCalendarFeedsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $feeds = CalendarSource::orderBy('name')->get()
            ->map(fn (CalendarSource $feed) => ['id' => $feed->id, 'name' => $feed->name, 'url' => $feed->url, 'color' => $feed->color])
            ->all();

        return Response::json(['feeds' => $feeds]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
