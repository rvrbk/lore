<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Models\Contact;
use App\Services\Contacts\ContactRoles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Make a contact a prospect or a client')]
#[Description('Give a contact the role of prospect or client, linked to the same contact so the history stays in one place. A client needs the hourly rate: ask the user first. For a prospect that already exists, use convert-prospect-tool, which keeps the link.')]
#[IsDestructive]
class ConvertContactTool extends Tool
{
    use AdminOnly, BookkeepingInput;

    public function handle(Request $request, ContactRoles $roles): Response
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'to' => ['required', 'in:prospect,client'], 'rate' => ['required_if:to,client']]);

        $contact = Contact::find($data['id']);
        if ($contact === null) {
            return Response::error('No contact with that id.');
        }

        if ($data['to'] === 'prospect') {
            if ($contact->prospect()->exists()) {
                return Response::error('This contact already is a prospect.');
            }
            $roles->makeProspect($contact, $request->user());
        } else {
            if ($contact->client()->exists()) {
                return Response::error('This contact already is a client.');
            }
            $roles->makeClient($contact, $request->user(), $this->cents($data['rate'], 'rate'));
        }

        return Response::json(Presenter::contact($contact->refresh(), full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'to' => $schema->string()->enum(['prospect', 'client'])->required(),
            'rate' => $schema->string()->description('Euros per hour excluding BTW, e.g. "85,00". Required for a client.'),
        ];
    }
}
