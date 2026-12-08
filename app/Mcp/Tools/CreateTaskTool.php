<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\TaskFields;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Create a task')]
#[Description('Add a card to the bottom of a Kanban column (default todo). A #word in the title or description is saved as a tag and removed from the text.')]
#[IsDestructive]
class CreateTaskTool extends Tool
{
    use TaskFields;

    public function handle(Request $request): Response
    {
        $validated = $this->cleanChecklist($request->validate($this->fieldRules('required')));
        [$data, $tags] = Tag::liftHashtags($validated, ['title', 'description'], $validated['tags'] ?? null);

        $task = Task::createAtBottom(array_diff_key($data, array_flip(['tags', 'remind_at'])));
        $task->syncTagNames($tags);
        if (filled($data['remind_at'] ?? null)) {
            $task->syncReminder($data['remind_at']);
        }

        return Response::json(Presenter::task($task->refresh()->unsetRelations()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['title' => $schema->string()->required()] + $this->fieldSchema($schema);
    }
}
