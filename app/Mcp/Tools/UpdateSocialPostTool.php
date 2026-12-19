<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\SocialPostInput;
use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update a social post')]
#[Description('Change a LinkedIn post that is not yet published, or hold it (status held) and release it (status queued). Only the fields you pass change.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateSocialPostTool extends Tool
{
    use AdminOnly, SocialPostInput;

    public function handle(Request $request): Response
    {
        $post = SocialPost::find($request->get('id'));
        if ($post === null || ! $post->isEditable()) {
            return Response::error('No unpublished post with that id.');
        }

        $data = $request->validate(['project' => ['sometimes', Rule::in(SocialPost::PROJECTS)], 'status' => ['sometimes', Rule::in(['queued', 'held'])]] + $this->postRules('sometimes', $request->get('graphic')));
        if (isset($data['scheduled_at'])) {
            $data['scheduled_at'] = Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'));
        }
        if (($data['status'] ?? null) === 'queued') {
            $data += ['previewed_at' => null, 'error' => null];
        }

        $post->revise($data);

        return Response::json(Presenter::socialPost($post));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'project' => $schema->string()->enum(SocialPost::PROJECTS),
            'status' => $schema->string()->enum(['queued', 'held']),
        ] + $this->postSchema($schema);
    }
}
