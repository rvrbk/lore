<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Reminder;
use App\Models\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List reminders')]
#[Description('List reminders, soonest due first. Defaults to the open ones; pass include_completed for the 20 most recently completed as well. Filter with query (text in title or notes) or tag; a filtered list includes every matching completed one.')]
#[IsReadOnly]
class ListRemindersTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'include_completed' => ['nullable', 'boolean'],
            'query' => ['nullable', 'string', 'max:200'],
            'tag' => ['nullable', 'string', 'max:50'],
        ]);
        $tag = Tag::normalize($data['tag'] ?? null)[0] ?? null;
        $filtering = $tag !== null || ($data['query'] ?? '') !== '';
        $filtered = fn () => Reminder::matching($data['query'] ?? null)->withTag($tag)->with('tags');

        $reminders = $filtered()->open()->orderBy('due_at')->get();
        if ($data['include_completed'] ?? false) {
            $reminders = $reminders->concat($filtered()->whereNotNull('completed_at')->latest('completed_at')->when(! $filtering, fn ($query) => $query->limit(20))->get());
        }

        return Response::json(['reminders' => $reminders->map(fn (Reminder $reminder) => Presenter::reminder($reminder))->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'include_completed' => $schema->boolean(),
            'query' => $schema->string()->description('Text to look for in titles and notes.'),
            'tag' => $schema->string(),
        ];
    }
}
