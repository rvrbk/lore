<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\JournalEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List bookkeeping entries')]
#[Description('Search booked entries, newest first (at most 100).')]
#[IsReadOnly]
class ListEntriesTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer'],
            'query' => ['nullable', 'string', 'max:100'],
            'include_reversed' => ['nullable', 'boolean'],
        ]);

        $entries = JournalEntry::with('lines.account', 'reversal', 'attachments')
            ->unless($data['include_reversed'] ?? false, fn (Builder $q) => $q->withoutDeleted())
            ->when($data['year'] ?? null, fn (Builder $q, int $year) => $q->where('year', $year))
            ->when($data['query'] ?? null, fn (Builder $q, string $text) => $q->where(fn (Builder $either) => $either
                ->whereLike('description', '%'.$text.'%')
                ->orWhereLike('counterparty', '%'.$text.'%')))
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(100)
            ->get();

        return Response::json(['entries' => $entries->map(fn (JournalEntry $entry) => Presenter::entry($entry))->all()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer(),
            'include_reversed' => $schema->boolean()->description('Also show deleted entries and their reversals.'),
            'query' => $schema->string()->description('Part of the description or of the client or supplier name.'),
        ];
    }
}
