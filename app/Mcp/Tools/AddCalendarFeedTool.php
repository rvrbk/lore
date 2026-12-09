<?php

namespace App\Mcp\Tools;

use App\Models\CalendarSource;
use App\Services\CalendarAgenda;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a calendar feed')]
#[Description('Add an ICS calendar feed (an https:// or webcal:// address) to the dashboard agenda, e.g. a Meetup group or Luma calendar. The feed is downloaded straight away; the answer says whether that worked (loaded), and a feed that did not load is kept and retried by the daily refresh.')]
#[IsDestructive]
class AddCalendarFeedTool extends Tool
{
    public function handle(Request $request, CalendarAgenda $agenda): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'url' => ['required', 'string', 'max:2000', 'regex:#^(https?|webcal)://#i'],
            'color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
        ], ['url.regex' => 'Give the calendar\'s ICS address (it starts with https:// or webcal://).']);

        $feed = CalendarSource::create(['color' => '#818cf8', ...array_filter($data)]);
        $agenda->refresh();

        return Response::json(['id' => $feed->id, 'name' => $feed->name, 'url' => $feed->url, 'color' => $feed->color, 'loaded' => Cache::has($feed->cacheKey())]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Shown in the agenda legend, max 60 characters.')->required(),
            'url' => $schema->string()->description('The ICS address, starting with https:// or webcal://.')->required(),
            'color' => $schema->string()->description('Hex colour such as #f97316. Default #818cf8.'),
        ];
    }
}
