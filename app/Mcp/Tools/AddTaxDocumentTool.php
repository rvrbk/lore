<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Services\Bookkeeping\TaxDocuments;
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

#[Title('Add a tax document')]
#[Description('Get a single-use link to keep a copy of a filing (PDF or image, up to 10 MB) under Finance > Taxes, per year and quarter: a BTW return, ICP list or one-stop shop return belongs to a quarter (1 to 4), an income tax return to a year (quarter 0). Send the file to the link as multipart field "file" within 10 minutes.')]
#[IsDestructive]
class AddTaxDocumentTool extends Tool
{
    use AdminOnly;

    private const MINUTES = 10;

    public function handle(Request $request): Response
    {
        $data = $request->validate(TaxDocuments::periodRules());
        TaxDocuments::assertPeriod($data['kind'], (int) $data['quarter']);

        // Signed without the host, so it holds however the server is reached.
        $url = url(URL::temporarySignedRoute('api.bookkeeping.taxes', now()->addMinutes(self::MINUTES), [
            'user' => $request->user()->id, 'kind' => $data['kind'], 'year' => (int) $data['year'], 'quarter' => (int) $data['quarter'], 'nonce' => Str::random(32),
        ], absolute: false));

        return Response::json([
            'upload_url' => $url,
            'expires_in_minutes' => self::MINUTES,
            'example' => "curl --fail-with-body -F 'file=@/path/to/aangifte.pdf' '{$url}'",
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['btw', 'icp', 'oss', 'income_tax'])->description('btw, icp, oss or income_tax.')->required(),
            'year' => $schema->integer()->required(),
            'quarter' => $schema->integer()->enum([0, 1, 2, 3, 4])->description('1 to 4 for a quarterly return, 0 for the income tax return of the whole year.')->required(),
        ];
    }
}
