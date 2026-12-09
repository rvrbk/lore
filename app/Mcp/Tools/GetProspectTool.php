<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Prospect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get a prospect')]
#[Description('One prospect with its summary, fit reasons, source, notes and the drafted outreach message.')]
#[IsReadOnly]
class GetProspectTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $prospect = Prospect::find($request->get('id'));

        return $prospect === null ? Response::error('No prospect with that id.') : Response::json(Presenter::prospect($prospect, full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
