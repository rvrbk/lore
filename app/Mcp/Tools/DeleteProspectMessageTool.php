<?php

namespace App\Mcp\Tools;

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

#[Title('Delete a prospect message')]
#[Description('Permanently remove a logged message, for example one that was logged by mistake. Find its id with get-prospect-tool. Confirm with the user first.')]
#[IsDestructive]
class DeleteProspectMessageTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $message = ProspectMessage::find($request->get('id'));
        if ($message === null) {
            return Response::error('No prospect message with that id.');
        }

        $message->delete();

        return Response::json(['deleted' => $message->id]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
