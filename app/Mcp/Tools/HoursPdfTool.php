<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Download the hours PDF')]
#[Description('Get a single-use link, valid for 10 minutes, to download the hours of a year as a PDF (the urencriterium record).')]
#[IsReadOnly]
class HoursPdfTool extends Tool
{
    use AdminOnly;

    private const MINUTES = 10;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2200']]);

        $url = url(URL::temporarySignedRoute('api.hours.report', now()->addMinutes(self::MINUTES), [
            'user' => $request->user()->id, 'year' => (int) $data['year'], 'nonce' => Str::random(32),
        ], absolute: false));

        return Response::json(['download_url' => $url, 'expires_in_minutes' => self::MINUTES, 'example' => "curl --fail-with-body -OJ '{$url}'"]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->required(),
        ];
    }
}
