<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\UploadInput;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a file to Uploads')]
#[Description('Get a single-use link to add a file (up to 100 MB: PDF, image, Office, text, CSV or zip) to Uploads, or to the Files of a contact when you pass contact_id. Send the file to it as multipart field "file" within 10 minutes; the upload exists only once the file has arrived. The title defaults to the filename.')]
#[IsDestructive]
class AddUploadTool extends Tool
{
    use UploadInput;

    private const MINUTES = 10;

    public function handle(Request $request): Response
    {
        $details = $request->validate($this->uploadRules());
        if (! $this->contactExists($details['contact_id'] ?? null)) {
            return Response::error('No contact with that id.');
        }
        $details['contact_id'] = ($details['contact_id'] ?? null) ?: null;
        $nonce = Str::random(32);
        Cache::put('library-upload:'.$nonce, $details, now()->addMinutes(self::MINUTES));

        $url = url(URL::temporarySignedRoute('api.library.upload', now()->addMinutes(self::MINUTES), ['user' => $request->user()->id, 'nonce' => $nonce], absolute: false));

        return Response::json([
            'upload_url' => $url,
            'expires_in_minutes' => self::MINUTES,
            'example' => "curl --fail-with-body -H 'Accept: application/json' -F 'file=@/path/to/deck.pptx' '{$url}'",
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->uploadSchema($schema);
    }
}
