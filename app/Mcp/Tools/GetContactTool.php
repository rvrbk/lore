<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Contact;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get a contact')]
#[Description('One contact with all details, the roles it has (client, prospect) and its latest interactions.')]
#[IsReadOnly]
class GetContactTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $contact = Contact::find($request->get('id'));

        return $contact === null ? Response::error('No contact with that id.') : Response::json(Presenter::contact($contact, full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
