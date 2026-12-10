<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Log a prospect message')]
#[Description('Record a message the user sent to a prospect or received from one, and the channel it went through (email, linkedin, whatsapp, sms, phone, contact_form, in_person, other). Only log messages that really happened, with the text the user gave; never invent or paraphrase one. A sent message updates the prospect\'s last contacted time but not its status: use update-prospect-tool for that. occurred_at defaults to now.')]
#[IsDestructive]
class LogProspectMessageTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $prospect = Prospect::find($request->get('prospect_id'));
        if ($prospect === null) {
            return Response::error('No prospect with that id.');
        }

        $data = $request->validate(ProspectMessage::rules());

        $data['occurred_at'] ??= now();

        $message = $prospect->messages()->create($data);

        return Response::json(Presenter::prospectMessage($message));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'prospect_id' => $schema->integer()->required(),
            'direction' => $schema->string()->enum(array_keys(ProspectMessage::DIRECTIONS))->required()->description('sent: the user wrote to the prospect. received: the prospect wrote to the user.'),
            'channel' => $schema->string()->enum(array_keys(ProspectMessage::CHANNELS))->required()->description('Where the message was sent or received.'),
            'subject' => $schema->string()->description('Subject line, when the channel has one.'),
            'body' => $schema->string()->required()->description('The message text.'),
            'occurred_at' => $schema->string()->description('When it was sent or received, ISO 8601, not in the future. Defaults to now.'),
        ];
    }
}
