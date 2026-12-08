<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Models\TimeEntry;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Mark hours as billed')]
#[Description('Mark hours as billed without booking income, for invoices made elsewhere or before the books started. Give client and until, or undo_id to undo one entry. Confirm with the user first.')]
#[IsDestructive]
class MarkHoursBilledTool extends Tool
{
    use AdminOnly, HoursInput;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $request->validate(['client' => ['required_without:undo_id'], 'until' => ['required_without:undo_id', 'string'], 'undo_id' => ['nullable', 'integer']]);

        if (isset($data['undo_id'])) {
            $entry = TimeEntry::find($data['undo_id']);

            if ($entry === null) {
                return Response::error('No hours with that id.');
            }

            $hours->unmarkBilled($entry);

            return Response::json(Presenter::timeEntry($entry));
        }

        return Response::json(['marked' => $hours->markBilled($this->client($data['client']), $data['until'])]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Client name or id.'),
            'until' => $schema->string()->description('YYYY-MM-DD, inclusive.'),
            'undo_id' => $schema->integer()->description('Id of hours to make unbilled again.'),
        ];
    }
}
