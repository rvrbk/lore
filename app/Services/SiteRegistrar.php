<?php

namespace App\Services;

use App\Models\AnalyticsSite;
use App\Models\Monitor;
use App\Models\User;
use Throwable;

/**
 * Puts a site on Server health (uptime checks), optionally on Analytics (GA4 property) and Search Console, and wires
 * deploy-on-push. Shared by the Analytics page and the MCP tool, so both add a site the same way.
 */
class SiteRegistrar
{
    public function __construct(private GoogleAnalytics $analytics, private GitHubDeployHook $hook) {}

    /**
     * @param  array{name: string, url: string, deploy_path?: string|null, property_id?: string|null}  $data
     * @return array{monitor: Monitor, hook: string|null, hook_error: string|null}
     */
    public function register(array $data, User $subscriber, bool $showInSearch = true): array
    {
        $monitor = Monitor::create(['name' => $data['name'], 'url' => $data['url'], 'deploy_path' => $data['deploy_path'] ?? null, 'show_in_search' => $showInSearch]);
        $monitor->subscribers()->syncWithoutDetaching([$subscriber->id]);
        Monitor::check($monitor->newCollection([$monitor]));

        if (! empty($data['property_id'])) {
            AnalyticsSite::create(['name' => $data['name'], 'property_id' => $data['property_id']]);
            $this->analytics->forget();
        }

        $hook = null;
        $hookError = null;
        if ($monitor->deploy_path !== null && $this->hook->isConfigured()) {
            try {
                $hook = "Pushes to {$this->hook->install($monitor)} now deploy through Lore.";
            } catch (Throwable $e) {
                $hookError = "Site added, but deploy-on-push was not set up: {$e->getMessage()}";
            }
        }

        return ['monitor' => $monitor->fresh(), 'hook' => $hook, 'hook_error' => $hookError];
    }
}
