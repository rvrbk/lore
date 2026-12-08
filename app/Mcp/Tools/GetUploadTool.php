<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Upload;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\URL;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get an upload')]
#[Description('Get one upload with a download link that works for 10 minutes.')]
#[IsReadOnly]
class GetUploadTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $upload = Upload::find($data['id']);

        if ($upload === null) {
            return Response::error('No upload with that id.');
        }

        // Signed without the host, so it holds however the server is reached.
        $url = url(URL::temporarySignedRoute('api.library.download', now()->addMinutes(10), ['upload' => $upload->id], absolute: false));

        return Response::json(Presenter::upload($upload) + ['download_url' => $url]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
