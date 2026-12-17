<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Contact;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** The fields of a contact, for the tools that add and change one. */
trait ContactInput
{
    /**
     * @return array<string, Type>
     */
    private function contactSchema(JsonSchema $schema): array
    {
        return [
            'company' => $schema->string(),
            'role_title' => $schema->string()->description('For example "Business consultant".'),
            'expertise' => $schema->string()->description('What they are good at.'),
            'email' => $schema->string(),
            'phone' => $schema->string(),
            'linkedin_url' => $schema->string()->description('A linkedin.com address.'),
            'website' => $schema->string(),
            'country' => $schema->string()->description('Two-letter country code.'),
            'type' => $schema->string()->enum(array_keys(Contact::TYPES)),
            'met_via' => $schema->string()->description('Where they met, for example LinkedIn or a meetup.'),
            'notes' => $schema->string(),
            'follow_up_on' => $schema->string()->description('YYYY-MM-DD. Creates a reminder at 9:00 that day; empty clears it.'),
            'tags' => $schema->array()->items($schema->string())->description('Replaces the tags.'),
        ];
    }
}
