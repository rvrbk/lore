<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Models\TimeEntry;
use App\Services\Hours\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List hours')]
#[Description('List logged hours of a year, newest first (at most 200), with the total of everything that matches.')]
#[IsReadOnly]
class ListHoursTool extends Tool
{
    use AdminOnly, HoursInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2200'], 'month' => ['nullable', 'integer', 'between:1,12'],
            'client' => ['nullable'], 'state' => ['nullable', 'in:unbilled,billed,not_billable'],
        ]);
        $year = (int) ($data['year'] ?? today()->year);
        $first = Carbon::create($year, (int) ($data['month'] ?? 1), 1);
        $last = Carbon::create($year, (int) ($data['month'] ?? 12), 1)->endOfMonth();
        $client = filled($data['client'] ?? null) ? $this->client($data['client']) : null;

        $query = TimeEntry::with('client', 'journalEntry.reversal')
            ->whereDate('date', '>=', $first->toDateString())->whereDate('date', '<=', $last->toDateString())
            ->when($client, fn (Builder $q) => $q->where('client_id', $client->id))
            ->when($data['state'] ?? null, fn (Builder $q, string $state) => match ($state) {
                'billed' => $q->billed(),
                'unbilled' => $q->unbilled(),
                default => $q->where('billable', false)->whereNot(fn (Builder $b) => $b->billed()),
            });

        return Response::json([
            'total' => Duration::format((int) (clone $query)->sum('minutes')),
            'entries' => $query->orderByDesc('date')->orderByDesc('id')->limit(200)->get()->map(fn (TimeEntry $entry) => Presenter::timeEntry($entry))->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->description('Default this year.'),
            'month' => $schema->integer(),
            'client' => $schema->string()->description('Client name or id.'),
            'state' => $schema->string()->enum(['unbilled', 'billed', 'not_billable']),
        ];
    }
}
