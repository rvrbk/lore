<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Prospect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;

/** The fields add-prospect-tool and update-prospect-tool share. */
trait ProspectInput
{
    /**
     * @return array<string, mixed>
     */
    private function prospectRules(string $nameRule): array
    {
        return [
            'name' => [$nameRule, 'string', 'max:200'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'city' => ['nullable', 'string', 'max:200'],
            'industry' => ['nullable', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:200'],
            'contact_role' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:200'],
            'contact_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'company_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'source_url' => ['nullable', 'string', 'max:500'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'fit_score' => ['nullable', 'integer', 'between:0,100'],
            'fit_reasons' => ['nullable', 'array'],
            'fit_reasons.*' => ['string', 'max:300'],
            'solution' => ['nullable', Rule::in(Prospect::SOLUTIONS)],
            'suggested_angle' => ['nullable', 'string', 'max:1000'],
            'outreach_subject' => ['nullable', 'string', 'max:200'],
            'outreach_draft' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, Type>
     */
    private function prospectSchema(JsonSchema $schema): array
    {
        return [
            'website' => $schema->string()->description('Web address; a company with the same domain is only stored once.'),
            'country' => $schema->string()->description('Two-letter country code.'),
            'city' => $schema->string(),
            'industry' => $schema->string(),
            'contact_name' => $schema->string(),
            'contact_role' => $schema->string(),
            'contact_email' => $schema->string()->description('Only an address the company publishes itself.'),
            'contact_linkedin' => $schema->string()->description('LinkedIn profile of the contact, only when found on LinkedIn or the company site.'),
            'company_linkedin' => $schema->string()->description('LinkedIn company page.'),
            'source_url' => $schema->string()->description('The page that showed the company needs something.'),
            'summary' => $schema->string()->description('What the company does.'),
            'fit_score' => $schema->integer()->description('0-100: how well it fits the search profile.'),
            'fit_reasons' => $schema->array()->items($schema->string())->description('Short reasons, each backed by something found.'),
            'solution' => $schema->string()->enum(Prospect::SOLUTIONS)->description('The verbeek.ug solution to lead with.'),
            'suggested_angle' => $schema->string(),
            'outreach_subject' => $schema->string()->description('Subject line for the message.'),
            'outreach_draft' => $schema->string()->description('The message body, without the subject.'),
            'notes' => $schema->string(),
        ];
    }
}
