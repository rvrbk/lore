<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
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

#[Title('Delete logged hours')]
#[Description('Delete logged hours that are not billed. Deleting is permanent: look them up and confirm with the user first.')]
#[IsDestructive]
class DeleteHoursTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $entry = TimeEntry::find($data['id']);

        if ($entry === null) {
            return Response::error('No hours with that id.');
        }

        $hours->delete($entry);

        return Response::json(['deleted' => $data['id']]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }
}
