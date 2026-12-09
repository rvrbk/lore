<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Prospect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Delete a prospect')]
#[Description('Permanently remove a prospect and the contact details stored with it, for example when the company asks to be forgotten. A client made from it stays. To only stop seeing it, set status dismissed instead. Confirm with the user first.')]
#[IsDestructive]
class DeleteProspectTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $prospect = Prospect::find($request->get('id'));
        if ($prospect === null) {
            return Response::error('No prospect with that id.');
        }

        $prospect->delete();

        return Response::json(['deleted' => $prospect->id]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
