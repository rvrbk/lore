<?php

namespace App\Services\Prospects;

use App\Models\Prospect;
use App\Models\ProspectProfile;
use App\Models\User;

/** Runs a search for one user and keeps the candidates it finds, skipping companies Lore already has. */
class ProspectFinder
{
    public function __construct(private ProspectAi $ai) {}

    /**
     * @return list<Prospect> the newly saved prospects, best fit first
     *
     * @throws ProspectSearchFailed
     */
    public function search(User $user, ?string $focus = null, ?int $limit = null): array
    {
        $profile = ProspectProfile::where('user_id', $user->id)->first();
        if (! $profile?->isComplete()) {
            throw new ProspectSearchFailed('Describe the ideal client first (update-prospect-profile-tool or the Prospects page).');
        }

        $known = Prospect::where('user_id', $user->id)->pluck('domain')->filter()->values()->all();
        $candidates = $this->ai->discover($profile, $focus, $known, min($limit ?? (int) config('services.anthropic.max_candidates'), 10));

        $saved = [];
        foreach ($candidates as $candidate) {
            $domain = Prospect::domainOf($candidate['website']);
            if ($domain !== null && in_array($domain, $known, true)) {
                continue;
            }

            $saved[] = Prospect::create($candidate + ['user_id' => $user->id, 'source' => 'search']);
            $known[] = $domain;
        }

        usort($saved, fn (Prospect $a, Prospect $b) => $b->fit_score <=> $a->fit_score);

        return $saved;
    }
}
