<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Mcp\Tools\Concerns\ProspectInput;
use App\Models\Prospect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Title('Update a prospect')]
#[Description('Change a prospect: its status (new, qualified, contacted, replied, won, lost, dismissed), notes, outreach draft or any detail. Only the fields you pass change. Use convert-prospect-tool, not status won, when a prospect becomes a client. Lore never contacts anyone: set contacted only after the user sent the message.')]
#[IsIdempotent]
#[IsDestructive]
class UpdateProspectTool extends Tool
{
    use AdminOnly, ProspectInput;

    public function handle(Request $request): Response
    {
        $prospect = Prospect::find($request->get('id'));
        if ($prospect === null) {
            return Response::error('No prospect with that id.');
        }

        $data = $request->validate(['status' => ['sometimes', Rule::in(array_diff(array_keys(Prospect::STATUSES), ['won']))]] + $this->prospectRules('sometimes'));

        if (($data['status'] ?? null) === 'contacted' && $prospect->status !== 'contacted') {
            $data['last_contacted_at'] = now();
        }
        if (isset($data['website']) && ($domain = Prospect::domainOf($data['website'])) !== null && Prospect::where('domain', $domain)->whereKeyNot($prospect->id)->exists()) {
            return Response::error('Another prospect already has the website '.$domain.'.');
        }

        $prospect->update($data);

        return Response::json(Presenter::prospect($prospect, full: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string(),
            'status' => $schema->string()->enum(array_diff(array_keys(Prospect::STATUSES), ['won'])),
        ] + $this->prospectSchema($schema);
    }
}
