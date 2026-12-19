<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsSite;
use App\Models\Monitor;
use App\Services\DeployImpact;
use App\Services\GoogleAnalytics;
use App\Services\PromptATool;
use App\Services\SearchConsole;
use App\Services\SiteRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(GoogleAnalytics $analytics, SearchConsole $searchConsole, DeployImpact $impact, PromptATool $promptATool): View
    {
        $monitors = Monitor::orderBy('name')->get();

        return view('analytics.index', [
            'monitors' => $monitors,
            'searchSites' => $monitors->where('show_in_search')->map(fn (Monitor $monitor) => ['monitor' => $monitor, 'report' => ($report = $searchConsole->report($monitor)) === null ? null : $report + ['impact' => $impact->forTraffic($monitor->name, $report['daily_impressions'])]])->when(! $searchConsole->isConfigured() || $searchConsole->properties() === null, fn ($rows) => collect()),
            'promptATool' => $promptATool->usage(),
            'promptAToolConfigured' => $promptATool->isConfigured(),
            'sites' => AnalyticsSite::orderBy('name')->get(),
            'analytics' => $analytics->summary(),
            'configured' => $analytics->isConfigured(),
            'hasCredentials' => $analytics->hasCredentials(),
        ]);
    }

    public function live(GoogleAnalytics $analytics): JsonResponse
    {
        $sites = $analytics->liveBySite();

        return response()->json([
            'total' => $sites === null ? null : array_sum($sites),
            'sites' => collect($sites ?? [])->filter()->map(fn (int $users, string $name) => ['name' => $name, 'users' => $users])->values(),
            'countries' => (object) ($analytics->liveByCountry() ?? []),
        ]);
    }

    public function store(Request $request, SiteRegistrar $registrar): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'url:http,https', 'max:2000'],
            'deploy_path' => ['nullable', 'regex:#^/var/www/[A-Za-z0-9._-]+$#'],
            'property_id' => ['nullable', 'regex:/^\d{6,15}$/', 'unique:analytics_sites,property_id'],
        ], ['deploy_path.regex' => 'Use the site\'s folder on the server, like /var/www/my-site.', 'property_id.regex' => 'Use the numeric GA4 property ID (Admin → Property details), not the G-XXXX measurement ID.']);

        $result = $registrar->register($data, $request->user(), $request->boolean('show_in_search', true));

        $redirect = redirect()->back(fallback: route('analytics.index'));
        if ($result['hook'] !== null) {
            $redirect->with('hook', $result['hook']);
        }
        if ($result['hook_error'] !== null) {
            $redirect->with('hook_error', $result['hook_error']);
        }

        return $redirect;
    }

    public function destroy(AnalyticsSite $site, GoogleAnalytics $analytics): RedirectResponse
    {
        $site->delete();
        $analytics->forget();

        return redirect()->route('analytics.index');
    }
}
