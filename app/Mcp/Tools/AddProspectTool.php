<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\ProspectInput;
use App\Models\Prospect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a prospect')]
#[Description('Add a potential client found by hand, from a link or a conversation. Only record what is true and public; never invent a contact or an email address. Refused when the website is already a prospect.')]
#[IsDestructive]
class AddProspectTool extends Tool
{
    use AdminOnly, ProspectInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate($this->prospectRules('required'));

        $domain = Prospect::domainOf($data['website'] ?? null);
        if ($domain !== null && Prospect::where('domain', $domain)->exists()) {
            return Response::error('A prospect with the website '.$domain.' already exists.');
        }

        return Response::json(Presenter::prospect(Prospect::create($data + ['source' => 'manual']), full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['name' => $schema->string()->required()] + $this->prospectSchema($schema);
    }
}
