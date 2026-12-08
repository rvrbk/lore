<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update a space')]
#[Description('Rename a wiki space, change its description or make it private or shared. Only the fields you pass change; the slug stays the same.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateSpaceTool extends Tool
{
    public function handle(Request $request): Response
    {
        $space = Space::where('slug', $request->get('space'))->first();
        if ($space === null) {
            return Response::error('No space with that slug.');
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'private' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('private', $data)) {
            if (! $space->canChangePrivacy($request->user())) {
                return Response::error('Only the creator of a space can change whether it is private.');
            }
            if ($data['private'] && ! $space->is_private && $space->hasPagesByOthers($request->user())) {
                return Response::error('This space holds pages made by another user, so it cannot be made private.');
            }
            $space->is_private = $data['private'];
        }
        $space->fill(array_intersect_key($data, array_flip(['name', 'description'])))->save();

        return Response::json(Presenter::space($space));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'space' => $schema->string()->description('Slug of the space, from list-spaces-tool.')->required(),
            'name' => $schema->string(),
            'description' => $schema->string()->nullable(),
            'private' => $schema->boolean()->description('Only the user can see a private space and its pages. Only its creator can change this.'),
        ];
    }
}
