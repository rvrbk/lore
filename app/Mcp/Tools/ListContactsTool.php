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

#[Title('List contacts')]
#[Description('List the people in the business network (partners, consultants, suppliers), newest changes last. Filter by a search text (name, company, email, expertise), type, tag, role (client, prospect or none) or follow-ups that are due. Archived contacts are left out unless asked for.')]
#[IsReadOnly]
class ListContactsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(Contact::TYPES))],
            'tag' => ['nullable', 'string'],
            'role' => ['nullable', 'in:client,prospect,none'],
            'follow_up_due' => ['nullable', 'boolean'],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $contacts = Contact::query()
            ->with(['client', 'prospect', 'tags'])
            ->matching($data['query'] ?? null)
            ->withTag($data['tag'] ?? null)
            ->withRole($data['role'] ?? null)
            ->when($data['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when($data['follow_up_due'] ?? false, fn ($query) => $query->followUpDue())
            ->unless($data['include_archived'] ?? false, fn ($query) => $query->whereNull('archived_at'))
            ->orderBy('name')
            ->get();

        return Response::json(['contacts' => $contacts->map(fn (Contact $contact) => Presenter::contact($contact))->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Text in the name, company, email or expertise.'),
            'type' => $schema->string()->enum(array_keys(Contact::TYPES)),
            'tag' => $schema->string(),
            'role' => $schema->string()->enum(['client', 'prospect', 'none'])->description('Contacts that also are a client or a prospect, or neither.'),
            'follow_up_due' => $schema->boolean()->description('Only contacts whose follow-up date is today or earlier.'),
            'include_archived' => $schema->boolean(),
        ];
    }
}
