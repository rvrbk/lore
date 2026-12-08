<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Services\Bookkeeping\TaxCalendar;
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

#[Title('Download a report PDF')]
#[Description('Get a single-use link, valid for 10 minutes, to download the BTW return of a quarter or the year report as a PDF.')]
#[IsReadOnly]
class ReportPdfTool extends Tool
{
    use AdminOnly;

    private const MINUTES = 10;

    public function handle(Request $request, TaxCalendar $calendar): Response
    {
        $data = $request->validate([
            'report' => ['required', 'in:btw,year'],
            'year' => ['required', 'integer', 'between:2000,2200'],
            'quarter' => ['required_if:report,btw', 'nullable', 'integer', 'between:1,4'],
        ]);
        $quarter = $data['report'] === 'btw' ? (int) $data['quarter'] : null;

        if (! $calendar->covers((int) $data['year'], (int) $quarter)) {
            return Response::error('The books have nothing for that period.');
        }

        $url = url(URL::temporarySignedRoute('api.bookkeeping.report', now()->addMinutes(self::MINUTES), array_filter([
            'user' => $request->user()->id, 'report' => $data['report'], 'year' => (int) $data['year'], 'quarter' => $quarter, 'nonce' => Str::random(32),
        ]), absolute: false));

        return Response::json([
            'download_url' => $url,
            'expires_in_minutes' => self::MINUTES,
            'example' => "curl --fail-with-body -OJ '{$url}'",
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->enum(['btw', 'year'])->required(),
            'year' => $schema->integer()->required(),
            'quarter' => $schema->integer()->enum([1, 2, 3, 4])->description('Needed for the BTW return.'),
        ];
    }
}
