<?php

namespace App\Mcp\Tools\Concerns;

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
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_ITEM],
            'tags.*' => ['string', 'max:50'],
        ];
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
            'tags' => $schema->array()->items($schema->string()),
        ];
    }
}
