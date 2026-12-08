<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Mcp\Tools\Concerns\HoursInput;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Log hours')]
#[Description('Log time worked on one day. Only log hours the user stated; never estimate or invent them.')]
#[IsDestructive]
class LogHoursTool extends Tool
{
    use AdminOnly, BookkeepingInput, HoursInput;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $this->hoursData($request, [
            'date' => ['required', 'string'], 'time' => ['required'], 'description' => ['required', 'string'],
            'client' => ['nullable'], 'billable' => ['nullable', 'boolean'], 'rate' => ['nullable'], 'request_key' => ['nullable', 'string'],
        ]);

        return Response::json(Presenter::timeEntry($hours->log($request->user(), $data)));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD.')->required(),
            'time' => $schema->string()->description('Like "1:30" or "1,5".')->required(),
            'description' => $schema->string()->description('What was done.')->required(),
            'client' => $schema->string()->description('Client name or id from list-clients-tool. Leave out for own business work such as admin or acquisition.'),
            'billable' => $schema->boolean()->description('Default true when there is a client.'),
            'rate' => $schema->string()->description('Only to differ from the client rate.'),
            'request_key' => $schema->string()->description('Any unique text for these hours; sending it again does not log them twice.'),
        ];
    }
}
