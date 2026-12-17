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

#[Title('Update a contact')]
#[Description('Change a contact: any detail, its tags, the follow-up date (which keeps a reminder), or archive it. Only the fields you pass change.')]
#[IsDestructive]
class UpdateContactTool extends Tool
{
    use AdminOnly, ContactInput;

    public function handle(Request $request): Response
    {
        $partial = collect(Contact::rules())->map(fn (array $rules) => ['sometimes', ...array_values(array_diff($rules, ['required']))])->all();
        $data = $request->validate(['id' => ['required', 'integer'], 'archived' => ['sometimes', 'boolean'], 'tags' => ['sometimes', 'nullable', 'array'], 'tags.*' => ['string']] + $partial);

        $contact = Contact::find($data['id']);
        if ($contact === null) {
            return Response::error('No contact with that id.');
        }

        if (Contact::emailTaken($data['email'] ?? null, $contact)) {
            return Response::error('Another contact already has this email.');
        }

        $values = collect($data)->except(['id', 'tags', 'archived'])->all();
        if (array_key_exists('archived', $data)) {
            $values['archived_at'] = $data['archived'] ? ($contact->archived_at ?? now()) : null;
        }

        $contact->update($values);

        if (array_key_exists('tags', $data)) {
            $contact->syncTagNames($data['tags']);
        }

        return Response::json(Presenter::contact($contact->refresh(), full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required(), 'name' => $schema->string(), 'archived' => $schema->boolean()] + $this->contactSchema($schema);
    }
}
