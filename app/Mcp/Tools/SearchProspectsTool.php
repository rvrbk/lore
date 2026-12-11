<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\ProspectProfile;
use App\Models\ProspectSearchPreset;
use App\Services\Prospects\ProspectSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Search for prospects')]
#[Description('Start a web search, with AI, for companies that could become verbeek.ug clients, matching the prospect profile. It takes a minute or two and runs in the background: the new prospects (scored, with a drafted message) appear in list-prospects-tool and the user gets a Telegram message. Pass a focus to aim it, such as "NGOs in Kampala", or the name or id of a saved search preset (one per market of the ideal client). Needs the ideal client to be described first; each run costs API credits, so do not repeat it without a reason.')]
#[IsDestructive]
class SearchProspectsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, ProspectSearch $search): Response
    {
        $data = $request->validate(['focus' => ['nullable', 'string', 'max:300'], 'preset' => ['nullable', 'string', 'max:60']]);

        if (ProspectProfile::first()?->isComplete() !== true) {
            return Response::error('Describe the ideal client first with update-prospect-profile-tool.');
        }

        $preset = null;
        if (filled($data['preset'] ?? null) && ($preset = ProspectSearchPreset::named($data['preset'])) === null) {
            return Response::error('No search preset with that name or id. The presets are on the Prospects page.');
        }

        $search->startFor($request->user(), $data['focus'] ?? null, $preset);

        return Response::json(['started' => true, 'note' => 'Searching. Check list-prospects-tool in a few minutes; a Telegram message follows when it is done.']);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'focus' => $schema->string()->description('Optional aim for this search, e.g. "logistics companies in Uganda".'),
            'preset' => $schema->string()->description('Optional name or id of a saved search preset, whose focus is used instead of a typed one.'),
        ];
    }
}
