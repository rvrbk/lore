<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Services\Bookkeeping\Money;
use App\Services\Hours\Duration;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get the hours summary')]
#[Description('The hours of a year against the urencriterium of 1,225, per month, and what is still unbilled per client. Also what the whole workspace worked, which is all its members\' hours added up.')]
#[IsReadOnly]
class GetHoursSummaryTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2200']]);
        $summary = $hours->summary($request->user(), (int) ($data['year'] ?? today()->year));

        return Response::json([
            'year' => $summary['year'],
            'total' => Duration::format($summary['minutes']),
            'client_work' => Duration::format($summary['client_minutes']),
            'other_work' => Duration::format($summary['other_minutes']),
            'target_hours' => HoursLog::TARGET_HOURS,
            'remaining' => Duration::format(max(0, $summary['target_minutes'] - $summary['minutes'])),
            'months' => array_map(fn (int $minutes) => Duration::format($minutes), $summary['months']),
            'workspace_total' => Duration::format($summary['workspace_minutes']),
            'members' => array_map(fn (array $member): array => ['name' => $member['name'], 'time' => Duration::format($member['minutes'])], $summary['members']),
            'unbilled' => array_map(fn (array $row): array => [
                'client' => $row['client'], 'client_id' => $row['client_id'], 'since' => $row['from'],
                'time' => Duration::format($row['minutes']), 'amount' => Money::format($row['amount']),
            ], $summary['unbilled']),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->description('Default this year.'),
        ];
    }
}
