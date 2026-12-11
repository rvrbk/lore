<?php

namespace App\Services\Prospects;

/** What the AI search came back with: the companies it proposes, the ones it looked at and dropped, and the web searches it ran. */
final readonly class ProspectDiscovery
{
    /**
     * @param  list<array<string, mixed>>  $candidates  see ProspectAi::discover()
     * @param  list<array{name: string, website: ?string, market: ?string, score: ?int, reason: string}>  $rejected
     * @param  list<string>  $queries
     */
    public function __construct(public array $candidates = [], public array $rejected = [], public array $queries = []) {}
}
