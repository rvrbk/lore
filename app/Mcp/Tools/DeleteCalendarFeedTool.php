<?php

namespace App\Mcp\Tools;

use App\Models\CalendarSource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Delete a calendar feed')]
#[Description('Remove a calendar feed from the dashboard agenda. Its events disappear from the agenda. Look the feed up with list-calendar-feeds-tool and confirm with the user first.')]
#[IsDestructive]
class DeleteCalendarFeedTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);

        $feed = CalendarSource::find($data['id']);
        if ($feed === null) {
            return Response::error('No calendar feed with that id.');
        }

        Cache::forget($feed->cacheKey());
        $feed->delete();

        return Response::json(['deleted' => $data['id']]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
