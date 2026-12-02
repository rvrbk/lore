<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads the daily AI call counts of Prompt a Tool, for the analytics page.
 * Cached briefly; any failure, or a missing URL or token, just hides the numbers.
 */
class PromptATool
{
    /** The kinds of AI call Prompt a Tool counts, with their labels. */
    public const KINDS = ['prompts' => 'Prompt sets', 'questions' => 'Follow-up questions', 'roast' => 'Idea roasts', 'surprise' => 'Surprise ideas'];

    public function isConfigured(): bool
    {
        return filled(config('services.prompt_a_tool.url')) && filled(config('services.prompt_a_tool.token'));
    }

    /**
     * @return array{daily: array<int, int>, days: array<int, string>, total: int, mcp: int, kinds: array<string, int>, accounts: array<int, array{name: string, email: string, last_active: Carbon, generations: int, mcp: bool}>}|null
     */
    public function usage(): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $result = Cache::get('prompt-a-tool.usage') ?? $this->fetch();

        return $result ? $this->summarise($result['rows'], $result['days'], $result['accounts'] ?? []) : null;
    }

    /**
     * Ask Prompt a Tool and keep a good answer for five minutes. A failure is not kept, so fixing the cause shows up straight away.
     *
     * @return array{days: int, rows: array<int, array<string, mixed>>, accounts: array<int, array<string, mixed>>}|null
     */
    private function fetch(): ?array
    {
        try {
            $response = Http::withToken(config('services.prompt_a_tool.token'))
                ->acceptJson()->timeout(3)
                ->get(rtrim(config('services.prompt_a_tool.url'), '/').'/integrations/lore/usage');
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful() || ! is_array($response->json('rows')) || ! is_int($response->json('days'))) {
            return null;
        }

        $accounts = $response->json('accounts');
        $result = ['days' => $response->json('days'), 'rows' => $response->json('rows'), 'accounts' => is_array($accounts) ? $accounts : []];
        Cache::put('prompt-a-tool.usage', $result, now()->addMinutes(5));

        return $result;
    }

    /**
     * @param  array<int, array{day: string, kind: string, source: string, count: int}>  $rows
     * @param  array<int, array{name: string, email: string, last_active: string, generations: int, mcp: bool}>  $accounts
     * @return array{daily: array<int, int>, days: array<int, string>, total: int, mcp: int, kinds: array<string, int>, accounts: array<int, array{name: string, email: string, last_active: Carbon, generations: int, mcp: bool}>}
     */
    private function summarise(array $rows, int $days, array $accounts): array
    {
        $labels = collect(range($days - 1, 0))->map(fn (int $ago) => today()->subDays($ago)->toDateString());
        $byDay = collect($rows)->groupBy('day')->map(fn ($group) => (int) $group->sum('count'));

        return [
            'days' => $labels->all(),
            'daily' => $labels->map(fn (string $day) => $byDay->get($day, 0))->all(),
            'total' => (int) collect($rows)->sum('count'),
            'mcp' => (int) collect($rows)->where('source', 'mcp')->sum('count'),
            'kinds' => collect(self::KINDS)->map(fn (string $label, string $kind) => (int) collect($rows)->where('kind', $kind)->sum('count'))->all(),
            'accounts' => collect($accounts)->map(fn (array $account) => [...$account, 'last_active' => Carbon::parse($account['last_active'])])->all(),
        ];
    }
}
