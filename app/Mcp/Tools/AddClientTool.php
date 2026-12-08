<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Services\Hours\HoursLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a client')]
#[Description('Add a client to log hours for.')]
#[IsDestructive]
class AddClientTool extends Tool
{
    use AdminOnly, BookkeepingInput;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $request->validate(['name' => ['required', 'string'], 'rate' => ['required'], 'country' => ['nullable', 'string'], 'vat_number' => ['nullable', 'string'],
            'street' => ['nullable', 'string'], 'postal_code' => ['nullable', 'string'], 'city' => ['nullable', 'string'], 'email' => ['nullable', 'string']]);

        return Response::json(Presenter::client($hours->addClient($request->user(), ['rate' => $this->cents($data['rate'], 'rate')] + $data)));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'rate' => $schema->string()->description('Euros per hour excluding BTW, e.g. "85,00".')->required(),
            'country' => $schema->string()->description('Two-letter country code.'),
            'vat_number' => $schema->string(),
            'street' => $schema->string()->description('Street and number; invoices need the address and country.'),
            'postal_code' => $schema->string(),
            'city' => $schema->string(),
            'email' => $schema->string(),
        ];
    }
}
