<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Contact;
use App\Models\ContactInteraction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Log a contact interaction')]
#[Description('Record that the user was in touch with a contact: the channel (linkedin, email, call, meeting, whatsapp, other) and a short note. Only log what really happened, in the user\'s words; never invent one. happened_on defaults to today.')]
#[IsDestructive]
class LogContactInteractionTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $contact = Contact::find($request->get('contact_id'));
        if ($contact === null) {
            return Response::error('No contact with that id.');
        }

        $data = $request->validate(ContactInteraction::rules());
        $data['happened_on'] ??= today();

        return Response::json(Presenter::contactInteraction($contact->interactions()->create($data)));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'contact_id' => $schema->integer()->required(),
            'channel' => $schema->string()->enum(array_keys(ContactInteraction::CHANNELS))->required(),
            'note' => $schema->string()->required()->description('What was said or agreed.'),
            'happened_on' => $schema->string()->description('YYYY-MM-DD, not in the future. Defaults to today.'),
        ];
    }
}
