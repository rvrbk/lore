<?php

namespace App\Mcp\Tools;

use App\Models\Upload;
use App\Services\Library;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Delete an upload')]
#[Description('Permanently delete an upload and its file. Confirm with the user first.')]
#[IsDestructive]
class DeleteUploadTool extends Tool
{
    public function handle(Request $request, Library $library): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);

        $upload = Upload::find($data['id']);
        if ($upload === null) {
            return Response::error('No upload with that id.');
        }

        $library->delete($upload);

        return Response::json(['deleted' => $data['id']]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
