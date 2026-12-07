<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\SocialPostInput;
use App\Models\SocialPost;
use App\Services\SocialSchedule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Queue a LinkedIn post. It publishes on its own after a Telegram preview, unless the user holds it.')]
class QueueSocialPostTool extends Tool
{
    use AdminOnly, SocialPostInput;

    public function handle(Request $request, SocialSchedule $schedule): Response
    {
        $data = $request->validate(['project' => ['required', Rule::in(array_keys(SocialPost::PROJECTS))]] + $this->postRules('required', $request->get('graphic')));

        $data['scheduled_at'] = isset($data['scheduled_at'])
            ? Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'))
            : $schedule->nextSlot($data['project']);

        $post = SocialPost::create($data + ['user_id' => $request->user()->id]);

        return Response::json(Presenter::socialPost($post));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $fields = $this->postSchema($schema);
        foreach (['subject', 'body', 'graphic'] as $field) {
            $fields[$field]->required();
        }

        return ['project' => $schema->string()->enum(array_keys(SocialPost::PROJECTS))->required()] + $fields;
    }
}
