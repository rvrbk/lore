<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\BookkeepingInput;
use App\Models\Prospect;
use App\Services\Prospects\ProspectConverter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Convert a prospect to a client')]
#[Description('Make a prospect that agreed to work together a client, so hours and invoices can start, and mark it won. Ask the user for the hourly rate first; the address for invoices can be added with update-client-tool.')]
#[IsDestructive]
class ConvertProspectTool extends Tool
{
    use AdminOnly, BookkeepingInput;

    public function handle(Request $request, ProspectConverter $converter): Response
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'rate' => ['required']]);

        $prospect = Prospect::find($data['id']);
        if ($prospect === null) {
            return Response::error('No prospect with that id.');
        }
        if ($prospect->client_id !== null) {
            return Response::error('This prospect already is a client (id '.$prospect->client_id.').');
        }

        $client = $converter->convert($prospect, $this->cents($data['rate'], 'rate'));

        return Response::json(['client' => Presenter::client($client), 'prospect' => Presenter::prospect($prospect->refresh())]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'rate' => $schema->string()->description('Euros per hour excluding BTW, e.g. "85,00".')->required(),
        ];
    }
}
