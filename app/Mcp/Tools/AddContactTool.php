<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\ContactInput;
use App\Models\Contact;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a contact')]
#[Description('Add a person to the business network. Call list-contacts-tool first: refused when a contact with the same email exists. Only record what the user told you or what is public; never invent an email address or a LinkedIn link.')]
#[IsDestructive]
class AddContactTool extends Tool
{
    use AdminOnly, ContactInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['type' => ['nullable', 'in:'.implode(',', array_keys(Contact::TYPES))], 'tags' => ['nullable', 'array'], 'tags.*' => ['string']] + Contact::rules());
        $data['type'] ??= 'network';

        if (Contact::emailTaken($data['email'] ?? null)) {
            return Response::error('A contact with this email already exists.');
        }

        $contact = Contact::create(collect($data)->except('tags')->all() + ['user_id' => $request->user()->id]);
        $contact->syncTagNames($data['tags'] ?? null);

        return Response::json(Presenter::contact($contact->refresh(), full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['name' => $schema->string()->required()] + $this->contactSchema($schema);
    }
}
