<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Prospect;
use App\Models\ProspectProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List prospects')]
#[Description('Potential clients for verbeek.ug, best fit first, with the search profile. Filter by status or minimum fit score. Call this before searching, so new searches skip what is already known.')]
#[IsReadOnly]
class ListProspectsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(Prospect::STATUSES))], 'min_score' => ['nullable', 'integer', 'between:0,100']]);

        $prospects = Prospect::query()
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($data['min_score'] ?? null, fn ($query, int $score) => $query->where('fit_score', '>=', $score))
            ->orderByDesc('fit_score')->latest()->limit(100)->get();

        return Response::json([
            'profile' => Presenter::prospectProfile(ProspectProfile::first()),
            'prospects' => $prospects->map(fn (Prospect $prospect) => Presenter::prospect($prospect))->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_keys(Prospect::STATUSES)),
            'min_score' => $schema->integer()->description('Only prospects with at least this fit score (0-100).'),
        ];
    }
}
