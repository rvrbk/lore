<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\SocialPost;
use App\Services\SocialCarousel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** The social post fields shared by the queue and update tools. */
trait SocialPostInput
{
    /**
     * @return array<string, array<int, mixed>>
     */
    private function postRules(string $presence): array
    {
        $rules = SocialCarousel::rules();
        array_unshift($rules['slides'], $presence);

        return [
            'subject' => [$presence, 'string', 'max:120'],
            'body' => [$presence, 'string', 'max:'.SocialPost::MAX_BODY, 'not_regex:/\b(tired|sick|fed up) of\b/i'],
            'scheduled_at' => ['sometimes', 'date', 'after:now'],
        ] + $rules;
    }

    /**
     * @return array<string, Type>
     */
    private function postSchema(JsonSchema $schema): array
    {
        $column = fn () => $schema->object([
            'heading' => $schema->string()->required(),
            'items' => $schema->array()->items($schema->string())->required(),
        ]);

        return [
            'subject' => $schema->string()->description('Short title of the topic; LinkedIn shows it above the infographic.'),
            'body' => $schema->string()->description('The post text, plain text with #hashtags and a link, at most 3000 characters.'),
            'slides' => $schema->array()->items($schema->object([
                'layout' => $schema->string()->enum(SocialCarousel::LAYOUTS)->required(),
                'title' => $schema->string()->description('At most 70 characters.')->required(),
                'kicker' => $schema->string()->description('Small label above the title, at most 40.'),
                'text' => $schema->string()->description('Not on list, steps or compare slides. At most 140.'),
                'value' => $schema->string()->description('stat only: the big figure, at most 7.'),
                'items' => $schema->array()->items($schema->string())->description('list and steps: up to 4, at most 70 each.'),
                'left' => $column()->description('compare only: heading (24) and up to 3 items (40).'),
                'right' => $column()->description('compare only.'),
            ]))->description('The infographic, 1 to 10 square slides. Usually a cover, two to four content slides and a closing.'),
            'scheduled_at' => $schema->string()->description('ISO 8601 with UTC offset. Default: the project\'s next free day.'),
        ];
    }
}
