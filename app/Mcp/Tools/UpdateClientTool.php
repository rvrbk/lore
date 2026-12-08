<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Models\Client;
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

#[Title('Update a client')]
#[Description('Change a client: name, rate, address, email, country, BTW number, or archive it. A new rate applies to hours logged from now on.')]
#[IsDestructive]
class UpdateClientTool extends Tool
{
    use AdminOnly, BookkeepingInput;

    public function handle(Request $request, HoursLog $hours): Response
    {
        $data = $request->validate([
            'id' => ['required', 'integer'], 'name' => ['sometimes', 'string'], 'rate' => ['sometimes'], 'country' => ['sometimes', 'nullable', 'string'],
            'vat_number' => ['sometimes', 'nullable', 'string'], 'archived' => ['sometimes', 'boolean'],
            'street' => ['sometimes', 'nullable', 'string'], 'postal_code' => ['sometimes', 'nullable', 'string'], 'city' => ['sometimes', 'nullable', 'string'], 'email' => ['sometimes', 'nullable', 'string'],
        ]);
        $client = Client::find($data['id']);

        if ($client === null) {
            return Response::error('No client with that id.');
        }

        if (array_key_exists('rate', $data)) {
            $data['rate'] = $this->cents($data['rate'], 'rate');
        }

        return Response::json(Presenter::client($hours->updateClient($client, Arr::except($data, 'id'))));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string(),
            'rate' => $schema->string()->description('Euros per hour excluding BTW.'),
            'country' => $schema->string()->description('Two-letter country code.'),
            'vat_number' => $schema->string(),
            'street' => $schema->string()->description('Street and number; invoices need the address and country.'),
            'postal_code' => $schema->string(),
            'city' => $schema->string(),
            'email' => $schema->string(),
            'archived' => $schema->boolean(),
        ];
    }
}
