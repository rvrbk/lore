<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Contact;
use App\Models\Tag;
use App\Services\Library;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** The fields that describe an upload, as the add and update tools take them. */
trait UploadInput
{
    /**
     * @return array<string, list<string>>
     */
    protected function uploadRules(): array
    {
        return Library::detailRules() + [
            'contact_id' => ['nullable', 'integer'],
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_ITEM],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    /** Whether the contact exists in this workspace; no contact (null or 0) is fine. */
    protected function contactExists(?int $contactId): bool
    {
        return in_array($contactId, [null, 0], true) || Contact::whereKey($contactId)->exists();
    }

    /**
     * @return array<string, Type>
     */
    protected function uploadSchema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string(),
            'description' => $schema->string(),
            'category' => $schema->string()->description('One category; list-uploads-tool shows those in use. A new name creates one.'),
            'contact_id' => $schema->integer()->description('File it under this contact (list-contacts-tool) instead of Assets. On an update, 0 moves it back to Assets.'),
            'tags' => $schema->array()->items($schema->string()),
        ];
    }
}
