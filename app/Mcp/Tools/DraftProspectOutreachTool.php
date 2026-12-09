<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Prospect;
use App\Models\ProspectProfile;
use App\Services\Prospects\ProspectAi;
use App\Services\Prospects\ProspectSearchFailed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Draft outreach for a prospect')]
#[Description('Write a new first message (subject line and body) for a prospect from what Lore knows about it, and replace the stored draft. Nothing is sent: the user sends it themselves. Add notes or a different angle with update-prospect-tool first to steer it.')]
#[IsDestructive]
class DraftProspectOutreachTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, ProspectAi $ai): Response
    {
        $prospect = Prospect::find($request->get('id'));
        if ($prospect === null) {
            return Response::error('No prospect with that id.');
        }

        try {
            $draft = $ai->draftOutreach($prospect, ProspectProfile::firstOrNew());
        } catch (ProspectSearchFailed $exception) {
            return Response::error($exception->getMessage());
        }

        $prospect->update(['outreach_subject' => $draft['subject'], 'outreach_draft' => $draft['body']]);

        return Response::json(['id' => $prospect->id, 'outreach_subject' => $draft['subject'], 'outreach_draft' => $draft['body']]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
