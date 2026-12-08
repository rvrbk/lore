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

#[Title('Create a space')]
#[Description('Create a wiki space to hold pages. Check list-spaces-tool first so an existing one is reused.')]
#[IsDestructive]
class CreateSpaceTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'private' => ['sometimes', 'boolean'],
        ]);

        $space = new Space(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_private' => $data['private'] ?? false]);
        $space->created_by = $request->user()->id;
        $space->save();

        return Response::json(Presenter::space($space));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'description' => $schema->string(),
            'private' => $schema->boolean()->description('Only the user can see the space and its pages.'),
        ];
    }
}
