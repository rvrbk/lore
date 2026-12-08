<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Models\TimeEntry;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Update logged hours')]
#[Description('Change logged hours that are not billed. Only the fields given change.')]
#[IsDestructive]
class UpdateHoursTool extends Tool
{
    use AdminOnly, BookkeepingInput, HoursInput;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $this->hoursData($request, [
            'id' => ['required', 'integer'], 'date' => ['sometimes', 'string'], 'time' => ['sometimes'], 'description' => ['sometimes', 'string'],
            'client' => ['sometimes', 'nullable'], 'billable' => ['sometimes', 'boolean'], 'rate' => ['sometimes', 'nullable'],
        ]);
        $entry = TimeEntry::find($data['id']);

        return $entry ? Response::json(Presenter::timeEntry($hours->update($entry, Arr::except($data, 'id')))) : Response::error('No hours with that id.');
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'date' => $schema->string()->description('YYYY-MM-DD.'),
            'time' => $schema->string(),
            'description' => $schema->string(),
            'client' => $schema->string()->description('Client name or id; an empty string removes the client.'),
            'billable' => $schema->boolean(),
            'rate' => $schema->string(),
        ];
    }
}
