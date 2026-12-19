<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\AnalyticsSite;
use App\Models\Monitor;
use App\Services\SearchConsole;
use App\Services\SiteRegistrar;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a site')]
#[Description('Add a site to Server health (checked every minute, with alerts), and optionally to Analytics (GA4 property ID), Google Search Console reporting and deploy-on-push (server folder). The answer says whether the first check passed, whether Search Console already covers the site, and what is still missing. Look at the monitored sites first (get-search-console-tool without a site) so the same site is not added twice.')]
#[IsDestructive]
class AddSiteTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, SiteRegistrar $registrar, SearchConsole $searchConsole): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('monitors', 'name')],
            'url' => ['required', 'url:http,https', 'max:2000', Rule::unique('monitors', 'url')],
            'deploy_path' => ['nullable', 'regex:#^/var/www/[A-Za-z0-9._-]+$#'],
            'property_id' => ['nullable', 'regex:/^\d{6,15}$/', 'unique:analytics_sites,property_id'],
            'show_in_search' => ['nullable', 'boolean'],
        ], [
            'deploy_path.regex' => 'Use the site\'s folder on the server, like /var/www/my-site.',
            'property_id.regex' => 'Use the numeric GA4 property ID (Admin → Property details), not the G-XXXX measurement ID.',
        ]);

        $result = $registrar->register($data, $request->user(), (bool) ($data['show_in_search'] ?? true));
        /** @var Monitor $monitor */
        $monitor = $result['monitor'];

        $inSearchConsole = $monitor->show_in_search && $searchConsole->isConfigured() ? $searchConsole->propertyFor($monitor) !== null : null;
        $missing = array_values(array_filter([
            $monitor->is_up ? null : "The first check failed ({$monitor->error}); it keeps being retried every minute.",
            $data['property_id'] ?? null ? null : 'No GA4 property ID, so there are no analytics numbers yet.',
            $monitor->deploy_path === null ? 'No server folder, so pushes do not deploy through Lore.' : null,
            $inSearchConsole === false ? 'The Google service account is not a user on this site\'s Search Console property yet.' : null,
        ]));

        return Response::json([
            'id' => $monitor->id,
            'name' => $monitor->name,
            'url' => $monitor->url,
            'is_up' => $monitor->is_up,
            'status_code' => $monitor->status_code,
            'response_ms' => $monitor->response_ms,
            'in_analytics' => AnalyticsSite::where('name', $monitor->name)->exists(),
            'show_in_search' => $monitor->show_in_search,
            'in_search_console' => $inSearchConsole,
            'deploy_path' => $monitor->deploy_path,
            'deploy_on_push' => $result['hook'],
            'deploy_on_push_error' => $result['hook_error'],
            'still_missing' => $missing,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Shown on Server health and Analytics, max 100 characters, e.g. "Flowline".')->required(),
            'url' => $schema->string()->description('The address to check, starting with https://, e.g. https://flowline.africa.')->required(),
            'deploy_path' => $schema->string()->description('The site\'s folder on the server, like /var/www/flowline. Lets Lore deploy it and set up deploy-on-push.'),
            'property_id' => $schema->string()->description('Numeric GA4 property ID (Admin → Property details), not the G-XXXX measurement ID. Adds the site to Analytics.'),
            'show_in_search' => $schema->boolean()->description('Report the site in Google Search Console results. Default true.'),
        ];
    }
}
