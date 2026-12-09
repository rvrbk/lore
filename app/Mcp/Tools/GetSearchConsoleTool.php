<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\Monitor;
use App\Services\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get Google Search Console results')]
#[Description('How the monitored sites do in Google Search over the last 28 days: clicks, impressions, click-through rate, average position, top queries, sitemap errors and whether the home page is indexed. Without a site it lists every site shown on the analytics page; pass site (name or host) for the daily numbers and top queries, and url as well to check whether one page is indexed. Google reports a day or two late.')]
#[IsReadOnly]
class GetSearchConsoleTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, SearchConsole $searchConsole): Response
    {
        $data = $request->validate([
            'site' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:2048'],
        ]);

        if (! $searchConsole->isConfigured()) {
            return Response::error('No Google service account key is configured (GA_CREDENTIALS), so Search Console cannot be read.');
        }
        if ($searchConsole->properties() === null) {
            return Response::error('Google Search Console did not answer. Check that the Search Console API is enabled and try again.');
        }

        $site = trim((string) ($data['site'] ?? ''));
        if ($site === '') {
            return Response::json(['days' => SearchConsole::DAYS, 'sites' => Monitor::where('show_in_search', true)->orderBy('name')->get()
                ->map(fn (Monitor $monitor): array => ['site' => $monitor->name, 'host' => $monitor->host()] + $this->summary($searchConsole->report($monitor)))->all()]);
        }

        $monitor = Monitor::whereRaw('lower(name) = ?', [strtolower($site)])->first()
            ?? Monitor::orderBy('name')->get()->first(fn (Monitor $candidate) => strtolower($candidate->host()) === strtolower($site));
        if ($monitor === null) {
            return Response::error("No monitored site called \"{$site}\". Call this tool without a site to see them.");
        }

        $report = $searchConsole->report($monitor);
        if ($report === null) {
            return Response::error("{$monitor->name} is not in Search Console, or Google did not answer. Add the service account as a user on its property.");
        }

        $result = ['site' => $monitor->name, 'days' => SearchConsole::DAYS, 'from' => now()->subDays(SearchConsole::DAYS - 1)->toDateString()] + $report;

        if (! empty($data['url'])) {
            $result['inspected'] = ['url' => $data['url'], 'index' => $searchConsole->indexStatus($report['property'], $data['url'])];
        }

        return Response::json($result);
    }

    /**
     * @param  array<string, mixed>|null  $report
     * @return array<string, mixed>
     */
    private function summary(?array $report): array
    {
        if ($report === null) {
            return ['in_search_console' => false];
        }

        return ['in_search_console' => true] + array_diff_key($report, array_flip(['daily_clicks', 'daily_impressions']));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site' => $schema->string()->description('Name or host of a monitored site, e.g. verbeek.ug. Leave out for a summary of every site.'),
            'url' => $schema->string()->description('With site: a full page address to check against Google\'s index.'),
        ];
    }
}
