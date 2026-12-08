<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\JournalEntry;
use App\Services\Bookkeeping\Money;
use App\Services\Bookkeeping\YearReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get the year report')]
#[Description('Profit and loss of a year and the balance sheet at its end, in euros.')]
#[IsReadOnly]
class GetYearReportTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, YearReport $yearReport): Response
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2200']]);
        $report = $yearReport->for($request->user(), (int) $data['year']);

        foreach (['income', 'expenses', 'assets', 'liabilities', 'equity'] as $section) {
            $report[$section] = array_map(fn (array $row): array => ['amount' => Money::format($row['amount'])] + $row, $report[$section]);
        }

        $report['profit'] = Money::format($report['profit']);
        $report['result_to_date'] = Money::format($report['result_to_date']);
        $report['large_equipment_costs'] = $report['large_equipment_costs']->map(fn (JournalEntry $entry) => Presenter::entry($entry))->all();

        return Response::json($report);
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
