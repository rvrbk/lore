<?php

namespace App\Services;

use App\Models\Monitor;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds sitemap URLs that Google has not indexed and reminds the admins to request indexing for them. Google offers no API
 * for that request, so it stays a manual step in Search Console.
 */
class IndexingReminders
{
    /** Search Console accepts about this many indexing requests a day, so one reminder covers all sites together. */
    public const URLS_PER_DAY = 10;

    /** URLs inspected per site per run. Large sitemaps are covered over several runs. */
    public const INSPECTIONS_PER_RUN = 150;

    /** An indexed URL is not inspected again for this many days. */
    public const SKIP_INDEXED_DAYS = 60;

    /** A URL already listed in a reminder is not listed again for this many days, giving Google time to act. */
    public const SKIP_LISTED_DAYS = 28;

    /** Coverage states containing these words are deliberate or permanent, so requesting indexing would not help. */
    private const NOT_WORTH_REQUESTING = ['redirect', 'canonical', 'noindex', 'robots.txt', '404'];

    public function __construct(private SearchConsole $searchConsole) {}

    /**
     * Creates one reminder of at most a day's worth of URLs across the sites, unless an indexing reminder is still open or
     * one was already made today.
     *
     * @param  iterable<int, Monitor>  $monitors
     * @return int The number of URLs listed.
     */
    public function remind(iterable $monitors): int
    {
        $admins = User::where('role', User::ROLE_ADMIN)->get()->reject(fn (User $admin) => Reminder::where('user_id', $admin->id)
            ->where('title', Sql::like(), '%request indexing%')
            ->where(fn (Builder $query) => $query->whereNull('completed_at')->orWhere('created_at', '>=', today()))
            ->exists());
        if ($admins->isEmpty()) {
            return 0;
        }

        $sections = [];
        $listed = [];
        foreach ($monitors as $monitor) {
            $remaining = self::URLS_PER_DAY - count($listed);
            $property = $remaining > 0 ? $this->searchConsole->propertyFor($monitor) : null;
            $urls = $property !== null ? $this->unindexed($property, $this->sitemapUrls($monitor), $remaining) : [];
            if ($urls === []) {
                continue;
            }

            $sections[] = "{$monitor->name} (property {$monitor->host()}):\n"
                .implode("\n", array_map(fn (string $url, string $state) => "{$url}\n  {$state}", array_keys($urls), $urls));
            $listed = array_merge($listed, array_keys($urls));
        }
        if ($listed === []) {
            return 0;
        }

        $notes = "Search Console → pick the property → URL inspection → paste each URL → Request indexing.\n\n".implode("\n\n", $sections);
        $title = 'Request indexing: '.count($listed).(count($listed) === 1 ? ' URL' : ' URLs');

        foreach ($admins as $admin) {
            Reminder::create(['user_id' => $admin->id, 'title' => $title, 'notes' => $notes, 'due_at' => now()]);
        }
        foreach ($listed as $url) {
            Cache::put($this->skipKey($url), true, now()->addDays(self::SKIP_LISTED_DAYS));
        }

        return count($listed);
    }

    /**
     * @param  array<int, string>  $candidates
     * @return array<string, string> Coverage state by URL.
     */
    private function unindexed(string $property, array $candidates, int $limit): array
    {
        $found = [];
        $inspected = 0;

        foreach ($candidates as $url) {
            if (count($found) >= $limit || $inspected >= self::INSPECTIONS_PER_RUN) {
                break;
            }
            if (Cache::has($this->skipKey($url))) {
                continue;
            }

            $status = $this->searchConsole->indexStatus($property, $url);
            if ($status === null) {
                // Most likely out of quota or an outage: report what was found so far.
                break;
            }
            $inspected++;

            if ($status['verdict'] === 'PASS') {
                Cache::put($this->skipKey($url), true, now()->addDays(self::SKIP_INDEXED_DAYS));
            } elseif (! str($status['state'])->lower()->contains(self::NOT_WORTH_REQUESTING)) {
                $found[$url] = $status['state'];
            }
        }

        return $found;
    }

    /**
     * The page URLs in the site's /sitemap.xml, following a sitemap index one level down.
     *
     * @return array<int, string>
     */
    private function sitemapUrls(Monitor $monitor): array
    {
        [$isIndex, $locations] = $this->readSitemap(rtrim($monitor->url, '/').'/sitemap.xml');

        if ($isIndex) {
            $locations = array_merge([], ...array_map(fn (string $sitemap) => $this->readSitemap($sitemap)[1], $locations));
        }

        return array_values(array_unique($locations));
    }

    /**
     * @return array{0: bool, 1: array<int, string>} Whether it is a sitemap index, and its locations.
     */
    private function readSitemap(string $url): array
    {
        try {
            $response = Http::timeout(20)->get($url);
        } catch (Throwable) {
            return [false, []];
        }

        $xml = $response->successful() ? @simplexml_load_string($response->body()) : false;
        if ($xml === false) {
            return [false, []];
        }

        $isIndex = $xml->getName() === 'sitemapindex';
        $locations = [];
        foreach ($isIndex ? $xml->sitemap : $xml->url as $entry) {
            $locations[] = trim((string) $entry->loc);
        }

        return [$isIndex, array_values(array_filter($locations))];
    }

    private function skipKey(string $url): string
    {
        return 'search-console.indexing-skip.'.sha1($url);
    }
}
