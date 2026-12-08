<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Services\Bookkeeping\Money;
use App\Services\Bookkeeping\VatReturn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get a VAT return')]
#[Description('The figures of one quarter: BTW return boxes in whole euros, ICP list and one-stop shop overview. The user files it themselves.')]
#[IsReadOnly]
class GetVatReturnTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, VatReturn $vatReturn): Response
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2200'],
            'quarter' => ['required', 'integer', 'between:1,4'],
        ]);
        $report = $vatReturn->for($request->user(), (int) $data['year'], (int) $data['quarter']);

        $report['oss'] = array_map(fn (array $row): array => [
            'country' => $row['country'],
            'rate_percent' => Money::format($row['rate']),
            'amount' => Money::format($row['base']),
            'btw' => Money::format($row['tax']),
        ], $report['oss']);

        return Response::json($report);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->required(),
            'quarter' => $schema->integer()->enum([1, 2, 3, 4])->required(),
        ];
    }
}
