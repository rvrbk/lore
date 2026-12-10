<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\ProspectMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List prospect messages')]
#[Description('The logged conversation with prospects, newest first: one prospect (prospect_id) or all of them, optionally only sent or received messages, or one channel. Each message names the prospect and the channel it went through.')]
#[IsReadOnly]
class ListProspectMessagesTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'prospect_id' => ['nullable', 'integer'],
            'direction' => ['nullable', 'in:'.implode(',', array_keys(ProspectMessage::DIRECTIONS))],
            'channel' => ['nullable', 'in:'.implode(',', array_keys(ProspectMessage::CHANNELS))],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $messages = ProspectMessage::query()->with('prospect:id,name')
            ->when($data['prospect_id'] ?? null, fn ($query, $id) => $query->where('prospect_id', $id))
            ->when($data['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->when($data['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit($data['limit'] ?? 50)->get();

        return Response::json(['messages' => $messages->map(fn (ProspectMessage $message) => ['prospect' => $message->prospect->name] + Presenter::prospectMessage($message))->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'prospect_id' => $schema->integer(),
            'direction' => $schema->string()->enum(array_keys(ProspectMessage::DIRECTIONS)),
            'channel' => $schema->string()->enum(array_keys(ProspectMessage::CHANNELS)),
            'limit' => $schema->integer()->description('Default 50, at most 100.'),
        ];
    }
}
