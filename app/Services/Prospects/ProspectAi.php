<?php

namespace App\Services\Prospects;

use App\Models\Prospect;
use App\Models\ProspectProfile;

/** The AI side of prospecting: finds candidate companies on the web and writes outreach for them. */
interface ProspectAi
{
    /**
     * Researches companies that fit the profile. Each candidate carries what the web showed, a score and a drafted message.
     *
     * @param  list<string>  $knownDomains  companies already in Lore, to skip
     * @return list<array{name: string, website: ?string, country: ?string, city: ?string, industry: ?string, contact_name: ?string, contact_role: ?string, contact_email: ?string, contact_linkedin: ?string, company_linkedin: ?string, source_url: ?string, summary: ?string, fit_score: int, fit_reasons: list<string>, solution: ?string, suggested_angle: ?string, outreach_subject: ?string, outreach_draft: ?string}>
     *
     * @throws ProspectSearchFailed
     */
    public function discover(ProspectProfile $profile, ?string $focus, array $knownDomains, int $limit): array;

    /**
     * Writes a first message to a prospect, from what Lore knows about it.
     *
     * @return array{subject: ?string, body: string}
     *
     * @throws ProspectSearchFailed
     */
    public function draftOutreach(Prospect $prospect, ProspectProfile $profile): array;
}
