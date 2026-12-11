<?php

namespace App\Services\Prospects;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use App\Models\Prospect;
use App\Models\ProspectProfile;
use GuzzleHttp\Client as GuzzleClient;

/** Prospecting with Claude and its web search tool. */
class ClaudeProspectAi implements ProspectAi
{
    private const RULES = <<<'TEXT'
You research potential clients for a small software business and write first messages to them.

Rules:
- Use only public business information found on the web. Never invent a company, a contact, an email address or a fact. If something was not found, leave it null.
- Give a contact email only when it is published on the company's own website or a public directory entry for the company. Never guess an address pattern. A general address such as info@ is fine when nothing personal is published.
- Give a LinkedIn profile (contact_linkedin) only for a person who works there and whose profile or name and role you actually found; give the company's LinkedIn page as company_linkedin. Use the exact URL you saw, never build one from a name. When the contact is a person, fill contact_name and contact_role too.
- A company is a good prospect only when something you found shows a need for the services on offer. Say what you found in fit_reasons, one short sentence each.
- Messages: a subject line (under 60 characters, specific to the company, no clickbait, no emoji) and a short body (under 120 words), in the language the company works in (English when unsure), starting with a concrete observation about them. No flattery, no promises of results, numbers, customers or quotes. Only claim what the services text says. Never write "tired of", "sick of" or "fed up with". Sign off as Rik from verbeek.ug.
- Skip companies that match the exclusions.
TEXT;

    public function discover(ProspectProfile $profile, ?string $focus, array $knownDomains, int $limit): ProspectDiscovery
    {
        $prompt = "Find up to {$limit} companies that could become clients.\n\n"
            .'Ideal client: '.($profile->ideal_client ?: 'not described')."\n"
            .'Exclusions: '.($profile->exclusions ?: 'none')."\n"
            .($focus ? "Focus for this search: {$focus}\n" : '')
            .($knownDomains === [] ? '' : 'Already known, skip these: '.implode(', ', array_slice($knownDomains, 0, 200))."\n")
            ."\nAnswer with one JSON object and nothing else: {\"candidates\": [{\"name\", \"website\", \"country\" (ISO code), \"city\", \"industry\", \"contact_name\", \"contact_role\", \"contact_email\", \"contact_linkedin\" (profile URL of the contact), \"company_linkedin\" (company page URL), \"source_url\" (the page that showed the need), \"summary\" (two sentences on what they do), \"fit_score\" (0-100), \"fit_reasons\" (list of short strings), \"solution\" (one of: ".implode(', ', Prospect::SOLUTIONS).'), "suggested_angle" (one sentence), "market" (which part of the ideal client it matches, a few words), "outreach_subject", "outreach_draft" (the body, without the subject)}], "rejected": [{"name", "website", "market", "fit_score", "reason" (why it was dropped, one short sentence)}]}. In rejected, list up to 15 companies you looked at seriously and dropped, such as no sign of a need, too large, on the exclusions or already known; leave out the ones you only saw in passing. Best fit first. An empty candidates list is a fine answer.';

        $queries = [];
        $text = $this->ask($this->system($profile), $prompt, webSearch: true, queries: $queries);
        $data = $this->decode($text);

        $candidates = collect($data['candidates'] ?? [])->filter(fn ($candidate) => is_array($candidate) && filled($candidate['name'] ?? null));

        return new ProspectDiscovery(
            $candidates->take($limit)->map(fn (array $candidate) => $this->clean($candidate))->values()->all(),
            collect($data['rejected'] ?? [])
                ->filter(fn ($company) => is_array($company) && filled($company['name'] ?? null))
                ->merge($candidates->slice($limit)->map(fn (array $candidate) => $candidate + ['reason' => 'Over the limit of '.$limit.' per search.']))
                ->map(fn (array $company) => $this->cleanRejected($company))
                ->values()
                ->all(),
            $queries,
        );
    }

    public function suggestPresets(ProspectProfile $profile): array
    {
        $prompt = "Split this ideal client into focused searches, one per market or sector it names (4 to 8 in all). Each search is a name of at most 60 characters and a focus of at most 300 characters that says which kind of company, in which country or region, and which sign of need to look for.\n\n"
            .'Ideal client: '.$profile->ideal_client."\n"
            .'Exclusions: '.($profile->exclusions ?: 'none')."\n"
            .'Answer with one JSON object and nothing else: {"presets": [{"name": "...", "focus": "..."}]}.';

        $data = $this->decode($this->ask($this->system($profile), $prompt, webSearch: false));

        return collect($data['presets'] ?? [])
            ->filter(fn ($preset) => is_array($preset) && is_string($preset['name'] ?? null) && is_string($preset['focus'] ?? null) && trim($preset['name']) !== '' && trim($preset['focus']) !== '')
            ->map(fn (array $preset) => ['name' => mb_substr(trim($preset['name']), 0, 60), 'focus' => mb_substr(trim($preset['focus']), 0, 300)])
            ->take(8)
            ->values()
            ->all();
    }

    public function draftOutreach(Prospect $prospect, ProspectProfile $profile): array
    {
        $facts = array_filter([
            'Company' => $prospect->name,
            'Website' => $prospect->website,
            'Country' => $prospect->country,
            'Industry' => $prospect->industry,
            'What they do' => $prospect->summary,
            'Contact' => trim($prospect->contact_name.' '.$prospect->contact_role),
            'Contact email' => $prospect->contact_email,
            'Why they fit' => implode('; ', $prospect->fit_reasons ?? []),
            'Solution to lead with' => $prospect->solution,
            'Angle' => $prospect->suggested_angle,
            'Notes' => $prospect->notes,
        ]);

        $prompt = "Write the first message to this prospect, using only these facts:\n"
            .collect($facts)->map(fn ($value, $label) => "{$label}: {$value}")->implode("\n")
            ."\n\nAnswer with one JSON object and nothing else: {\"subject\": \"...\", \"message\": \"the body, without the subject\"}.";

        $text = trim($this->ask($this->system($profile), $prompt, webSearch: false));
        $data = $this->decode($text, required: false);
        $body = is_string($data['message'] ?? null) ? trim($data['message']) : '';

        return $body === ''
            ? ['subject' => null, 'body' => $text]
            : ['subject' => is_string($data['subject'] ?? null) && trim($data['subject']) !== '' ? trim($data['subject']) : null, 'body' => $body];
    }

    private function system(ProspectProfile $profile): string
    {
        return self::RULES."\n\nServices on offer:\n".($profile->services ?: ProspectProfile::DEFAULT_SERVICES);
    }

    /** @param  list<string>  $queries  filled with the web searches Claude ran */
    private function ask(string $system, string $prompt, bool $webSearch, array &$queries = []): string
    {
        $apiKey = config('services.anthropic.key');
        if (blank($apiKey)) {
            throw new ProspectSearchFailed('No Anthropic API key is set. Add ANTHROPIC_API_KEY to the .env file.');
        }

        $client = new Client(apiKey: $apiKey, requestOptions: ['transporter' => new GuzzleClient(['timeout' => 280]), 'maxRetries' => 1]);

        try {
            $message = $client->messages->create(
                model: config('services.anthropic.model'),
                maxTokens: 16000,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                tools: $webSearch ? [['type' => 'web_search_20260318', 'name' => 'web_search', 'maxUses' => 6]] : null,
                outputConfig: ['effort' => 'medium'],
            );
        } catch (APIException $exception) {
            throw new ProspectSearchFailed('Claude could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        if ($message->stopReason === 'pause_turn') {
            throw new ProspectSearchFailed('The web search did not finish in one turn. Try a narrower focus.');
        }
        if ($message->stopReason === 'refusal') {
            throw new ProspectSearchFailed('Claude declined this request.');
        }

        $queries = collect($message->content)
            ->filter(fn ($block) => $block->type === 'server_tool_use' && is_string($block->input['query'] ?? null))
            ->map(fn ($block) => $block->input['query'])
            ->values()
            ->all();

        return collect($message->content)->filter(fn ($block) => $block->type === 'text')->map(fn ($block) => $block->text)->implode('');
    }

    /** @return array<string, mixed> */
    private function decode(string $text, bool $required = true): array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start === false || $end === false ? null : json_decode(substr($text, $start, $end - $start + 1), true);

        if (! is_array($data) && ! $required) {
            return [];
        }

        return is_array($data) ? $data : throw new ProspectSearchFailed('The answer from Claude was not readable. Try again.');
    }

    /**
     * @param  array<string, mixed>  $company
     * @return array{name: string, website: ?string, market: ?string, score: ?int, reason: string}
     */
    private function cleanRejected(array $company): array
    {
        $text = fn (string $key): ?string => is_string($company[$key] ?? null) && trim($company[$key]) !== '' ? trim($company[$key]) : null;
        $score = $company['fit_score'] ?? $company['score'] ?? null;

        return [
            'name' => $text('name') ?? '',
            'website' => $text('website'),
            'market' => $text('market'),
            'score' => is_numeric($score) ? max(0, min(100, (int) $score)) : null,
            'reason' => $text('reason') ?? 'No reason given.',
        ];
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return array{name: string, website: ?string, country: ?string, city: ?string, industry: ?string, contact_name: ?string, contact_role: ?string, contact_email: ?string, contact_linkedin: ?string, company_linkedin: ?string, source_url: ?string, summary: ?string, fit_score: int, fit_reasons: list<string>, solution: ?string, suggested_angle: ?string, outreach_subject: ?string, outreach_draft: ?string, market: ?string}
     */
    private function clean(array $candidate): array
    {
        $text = fn (string $key): ?string => is_string($candidate[$key] ?? null) && trim($candidate[$key]) !== '' ? trim($candidate[$key]) : null;
        $linkedin = fn (string $key): ?string => ($value = $text($key)) !== null && preg_match('#^(https?://)?([a-z]{2,3}\.)?linkedin\.com/#i', $value) ? $value : null;
        $solution = $text('solution');

        return [
            'name' => $text('name') ?? '',
            'website' => $text('website'),
            'country' => $text('country'),
            'city' => $text('city'),
            'industry' => $text('industry'),
            'contact_name' => $text('contact_name'),
            'contact_role' => $text('contact_role'),
            'contact_email' => filter_var($text('contact_email'), FILTER_VALIDATE_EMAIL) ?: null,
            'contact_linkedin' => $linkedin('contact_linkedin'),
            'company_linkedin' => $linkedin('company_linkedin'),
            'source_url' => $text('source_url'),
            'summary' => $text('summary'),
            'fit_score' => max(0, min(100, (int) ($candidate['fit_score'] ?? 0))),
            'fit_reasons' => array_values(array_filter((array) ($candidate['fit_reasons'] ?? []), 'is_string')),
            'solution' => in_array($solution, Prospect::SOLUTIONS, true) ? $solution : null,
            'suggested_angle' => $text('suggested_angle'),
            'market' => $text('market'),
            'outreach_subject' => $text('outreach_subject'),
            'outreach_draft' => $text('outreach_draft'),
        ];
    }
}
