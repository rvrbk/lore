<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\SocialPost;
use App\Services\Social\Icons;
use App\Services\SocialInfographic;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** The social post fields shared by the queue and update tools. */
trait SocialPostInput
{
    /**
     * @return array<string, array<int, mixed>>
     */
    private function postRules(string $presence, mixed $graphic): array
    {
        // The rules inside the infographic only apply when one is given, or must be.
        $rules = [];
        if ($presence === 'required' || $graphic !== null) {
            $rules = SocialInfographic::rules(is_array($graphic) ? $graphic['layout'] ?? null : null);
            array_unshift($rules['graphic'], 'required');
        }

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
        $icon = fn () => $schema->string()->enum(array_keys(Icons::SHAPES));
        $side = fn () => $schema->object([
            'heading' => $schema->string()->required(),
            'items' => $schema->array()->items($schema->object(['icon' => $icon()->required(), 'label' => $schema->string()->required()]))->required(),
        ]);

        return [
            'subject' => $schema->string()->description('Short name of the feature or topic.'),
            'body' => $schema->string()->description('The post text, plain text with #hashtags and a link, at most 3000 characters.'),
            'graphic' => $schema->object([
                'layout' => $schema->string()->enum(array_keys(SocialInfographic::LAYOUTS))->description('flow: 2-4 steps (icon, label, detail). hub: a centre icon and exactly 4 items (icon, label, detail). compare: left and right. checks: 2-4 statements (status, label, detail). chat: 2-3 questions (label) with answers (detail). map: 3-4 places (icon, short label) on a terminal floor plan. arena: two Showdown characters facing each other (fighters, banner), no items.')->required(),
                'kicker' => $schema->string()->description('Small label above the title, at most 34.')->required(),
                'title' => $schema->string()->description('The one feature shown, at most 60.')->required(),
                'text' => $schema->string()->description('Line under the title, at most 100.'),
                'takeaway' => $schema->string()->description('Closing line, at most 80.')->required(),
                'icon' => $icon()->description('hub only: the centre.'),
                'items' => $schema->array()->items($schema->object([
                    'icon' => $icon(),
                    'status' => $schema->string()->enum(['ok', 'flag', 'no']),
                    'label' => $schema->string()->description('At most 40.')->required(),
                    'detail' => $schema->string()->description('At most 70.'),
                ])),
                'banner' => $schema->string()->description('arena only: the move that just landed, at most 28.'),
                'fighters' => $schema->array()->description('arena only: exactly two Showdown characters, left then right.')->items($schema->object([
                    'name' => $schema->string()->description('At most 28.')->required(),
                    'character' => $schema->string()->description('The roster name of the character, for the portrait, e.g. Batman.')->required(),
                    'hp' => $schema->integer()->description('Health left, 0 to 100.')->required(),
                    'detail' => $schema->string()->description('Under the health bar, e.g. its stats and trait, at most 44.'),
                ])),
                'left' => $side()->description('compare only, the old way: heading (20) and 2-4 items, labels at most 34.'),
                'right' => $side()->description('compare only, the better way.'),
            ])->description('One infographic that highlights a single feature.'),
            'scheduled_at' => $schema->string()->description('ISO 8601 with UTC offset. Default: the next day without a post.'),
        ];
    }
}
