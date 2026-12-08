<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\UploadInput;
use App\Models\Upload;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update an upload')]
#[Description('Change the title, description, category or tags of an upload; only the fields you pass change. The file itself cannot be replaced.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateUploadTool extends Tool
{
    use UploadInput;

    public function handle(Request $request): Response
    {
        $upload = Upload::find($request->get('id'));
        if ($upload === null) {
            return Response::error('No upload with that id.');
        }

        $data = $request->validate(['title' => ['sometimes', 'required', 'string', 'max:200']] + $this->uploadRules());

        if (array_key_exists('category', $data)) {
            $data['category'] = $data['category'] ?: null;
        }
        $upload->update(Arr::except($data, 'tags'));
        if (array_key_exists('tags', $request->all())) {
            $upload->syncTagNames($data['tags'] ?? null);
        }

        return Response::json(Presenter::upload($upload->unsetRelations()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()] + $this->uploadSchema($schema);
    }
}
