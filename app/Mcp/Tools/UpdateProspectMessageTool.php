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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update a prospect message')]
#[Description('Correct a logged message: its direction, channel, subject, text or time. Only the fields you pass change. Find the id with get-prospect-tool or list-prospect-messages-tool. Change the text only to what the user says it really was.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateProspectMessageTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $message = ProspectMessage::find($request->get('id'));
        if ($message === null) {
            return Response::error('No prospect message with that id.');
        }

        $rules = array_map(fn (array $rule) => ['sometimes', ...$rule], ProspectMessage::rules());
        $rules['subject'] = ['sometimes', 'nullable', 'string', 'max:200'];
        $rules['occurred_at'] = ['sometimes', 'date', 'before_or_equal:now'];

        $message->update($request->validate($rules));

        return Response::json(Presenter::prospectMessage($message));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'direction' => $schema->string()->enum(array_keys(ProspectMessage::DIRECTIONS)),
            'channel' => $schema->string()->enum(array_keys(ProspectMessage::CHANNELS)),
            'subject' => $schema->string(),
            'body' => $schema->string(),
            'occurred_at' => $schema->string()->description('ISO 8601, not in the future.'),
        ];
    }
}
