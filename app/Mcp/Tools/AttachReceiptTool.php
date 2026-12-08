<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\JournalEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Attach a receipt')]
#[Description('Get a single-use link to attach a receipt (PDF or image, up to 10 MB) to a booked entry. Send the file to it as multipart field "file" within 10 minutes. A receipt cannot be removed afterwards.')]
#[IsDestructive]
class AttachReceiptTool extends Tool
{
    use AdminOnly;

    private const MINUTES = 10;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $entry = JournalEntry::find($data['id']);

        if ($entry === null) {
            return Response::error('No entry with that id.');
        }

        // Signed without the host, so it holds however the server is reached.
        $url = url(URL::temporarySignedRoute('api.bookkeeping.receipt', now()->addMinutes(self::MINUTES), ['entry' => $entry->id, 'nonce' => Str::random(32)], absolute: false));

        return Response::json([
            'upload_url' => $url,
            'expires_in_minutes' => self::MINUTES,
            'example' => "curl --fail-with-body -F 'file=@/path/to/receipt.pdf' '{$url}'",
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The entry the receipt belongs to.')->required(),
        ];
    }
}
