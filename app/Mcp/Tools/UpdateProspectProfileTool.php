<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\ProspectProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update the prospect profile')]
#[Description('Set what the prospect search looks for: the ideal client (industries, countries, size, the problem they have), what to skip, and optionally the services on offer. The search will not run until the ideal client is described. Only the fields you pass change.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateProspectProfileTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'ideal_client' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'exclusions' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'services' => ['sometimes', 'nullable', 'string', 'max:3000'],
        ]);

        $profile = ProspectProfile::firstOrNew();
        $profile->fill($data)->save();

        return Response::json(Presenter::prospectProfile($profile));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'ideal_client' => $schema->string()->description('Who to look for: industries, countries, company size and the problem they have.'),
            'exclusions' => $schema->string()->description('Kinds of companies to skip.'),
            'services' => $schema->string()->description('What verbeek.ug offers, in a few sentences. Leave unset to keep the standard description of its solutions.'),
        ];
    }
}
