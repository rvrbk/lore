<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\ProspectProfile;
use App\Models\ProspectSearchPreset;
use App\Models\ProspectSearchRun;
use App\Models\Reminder;
use App\Models\User;
use App\Services\Prospects\ClaudeProspectAi;
use App\Services\Prospects\ProspectAi;
use App\Services\Prospects\ProspectDiscovery;
use App\Services\Prospects\ProspectSearch;
use App\Services\Prospects\ProspectSearchFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ProspectTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.token' => 'bot']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'telegram_chat_id' => '42']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @param  list<array<string, mixed>>  $rejected
     */
    private function fakeAi(array $candidates = [], ?string $draft = 'Hello from verbeek.ug', array $rejected = []): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $this->app->instance(ProspectAi::class, new class($candidates, $draft, $rejected) implements ProspectAi
        {
            /** @var list<string> */
            public array $skipped = [];

            public function __construct(private array $candidates, private ?string $draft, private array $rejected) {}

            public function discover(ProspectProfile $profile, ?string $focus, array $knownDomains, int $limit): ProspectDiscovery
            {
                $this->skipped = $knownDomains;

                return new ProspectDiscovery($this->candidates, $this->rejected, ['logistics Kampala']);
            }

            public function suggestPresets(ProspectProfile $profile): array
            {
                return [['name' => 'Freight Kampala', 'focus' => 'Freight forwarders in Kampala on paper records'], ['name' => 'NGOs', 'focus' => 'NGOs in East Africa tracking beneficiaries']];
            }

            public function draftOutreach(Prospect $prospect, ProspectProfile $profile): array
            {
                return ['subject' => 'Records for '.$prospect->name, 'body' => $this->draft ?? throw new ProspectSearchFailed('No API key.')];
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(string $name, string $website, int $score): array
    {
        return ['name' => $name, 'website' => $website, 'country' => 'UG', 'city' => null, 'industry' => null, 'contact_name' => null, 'contact_role' => null,
            'contact_email' => null, 'source_url' => null, 'summary' => null, 'fit_score' => $score, 'fit_reasons' => ['Runs on paper'], 'solution' => 'records-software',
            'suggested_angle' => null, 'outreach_subject' => 'Hello '.$name, 'outreach_draft' => 'Hi '.$name];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{error: bool, data: array<string, mixed>}
     */
    private function callTool(string $tool, array $arguments = []): array
    {
        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();

        return [
            'error' => (bool) $response->json('result.isError') || $response->json('error') !== null,
            'data' => json_decode($response->json('result.content.0.text') ?? '', true) ?? [],
        ];
    }

    public function test_a_search_saves_new_companies_best_fit_first_and_skips_known_ones(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        Prospect::factory()->create(['user_id' => $this->admin->id, 'website' => 'https://www.known.ug/about']);
        $this->fakeAi([$this->candidate('Low', 'low.ug', 40), $this->candidate('Known again', 'http://known.ug', 90), $this->candidate('High', 'https://high.ug', 85)]);

        $found = $this->app->make(ProspectSearch::class)->run($this->admin, 'logistics');

        $this->assertSame(['High', 'Low'], array_map(fn (Prospect $prospect) => $prospect->name, $found));
        $this->assertSame(3, Prospect::count());
        $this->assertSame(['known.ug'], $this->app->make(ProspectAi::class)->skipped);
        $this->assertSame('search', Prospect::where('name', 'High')->value('source'));
        $this->assertSame('Hello High', Prospect::where('name', 'High')->value('outreach_subject'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'telegram') && str_contains($request['text'], 'High (85)'));
    }

    public function test_a_search_skips_companies_whose_website_does_not_answer_and_says_so(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true]),
            'dead.ug*' => fn () => throw new ConnectionException('timeout'),
            'broken.ug*' => Http::response('', 503),
            'nohead.ug*' => Http::sequence()->push('', 405)->push('<html></html>', 200),
        ]);
        $this->fakeAi([
            $this->candidate('Dead', 'https://dead.ug/', 90),
            $this->candidate('Broken', 'broken.ug', 80),
            $this->candidate('No site', '', 75),
            $this->candidate('No head', 'nohead.ug', 70),
            $this->candidate('Fine', 'fine.ug', 60),
        ]);

        $found = $this->app->make(ProspectSearch::class)->run($this->admin, null);

        $this->assertSame(['No head', 'Fine'], array_map(fn (Prospect $prospect) => $prospect->name, $found));
        $this->assertSame(2, Prospect::count());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'telegram') && str_contains($request['text'], 'Skipped, website not reachable: Dead, Broken, No site'));
    }

    public function test_a_search_logs_every_company_it_considered_with_the_reason_and_reports_the_counts(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        Prospect::factory()->create(['user_id' => $this->admin->id, 'website' => 'https://known.ug']);
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true]),
            'dead.ug*' => Http::response('', 503),
            '*' => Http::response('', 200),
        ]);
        $this->fakeAi(
            [$this->candidate('Good', 'good.ug', 85), $this->candidate('Known again', 'known.ug', 90), $this->candidate('Dead', 'dead.ug', 70)],
            rejected: [['name' => 'Giant Corp', 'website' => 'giant.com', 'market' => 'Freight', 'score' => 20, 'reason' => 'Too large.']],
        );

        $this->app->make(ProspectSearch::class)->run($this->admin, 'freight');

        $run = ProspectSearchRun::firstOrFail();
        $this->assertSame(['done', 'freight', ['logistics Kampala']], [$run->status, $run->focus, $run->queries]);
        $this->assertSame(
            [['Giant Corp', false, 'Too large.'], ['Good', true, 'Saved as a new prospect.'], ['Known again', false, 'Already in Lore.'], ['Dead', false, 'Website did not answer.']],
            array_map(fn (array $company) => [$company['name'], $company['accepted'], $company['reason']], $run->candidates),
        );
        Http::assertSent(fn ($request) => str_contains($request->url(), 'telegram') && str_contains($request['text'], '4 considered, 1 added, 3 rejected'));

        $this->actingAs($this->admin)->get(route('prospects.searches'))->assertOk()->assertSee('Giant Corp')->assertSee('Too large.')->assertSee('Already in Lore.')->assertSee('freight');
    }

    public function test_the_real_ai_class_loads_and_returns_a_discovery(): void
    {
        $this->assertInstanceOf(ProspectAi::class, $this->app->make(ProspectAi::class));
        $this->assertSame(ProspectDiscovery::class, (new \ReflectionMethod(ClaudeProspectAi::class, 'discover'))->getReturnType()->getName());
    }

    public function test_a_search_that_crashes_is_logged_as_failed_instead_of_looking_empty(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        $this->mock(ProspectAi::class, fn ($mock) => $mock->shouldReceive('discover')->andThrow(new RuntimeException('cURL error 28: timed out')));

        $this->assertSame([], $this->app->make(ProspectSearch::class)->run($this->admin, null));

        $run = ProspectSearchRun::firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('timed out', $run->error);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'telegram') && str_contains($request['text'], 'Prospect search failed'));
    }

    public function test_presets_are_made_from_the_profile_and_start_a_focused_search(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        ProspectSearchPreset::factory()->create(['user_id' => $this->admin->id, 'name' => 'Mine', 'focus' => 'Hand made focus']);
        $this->fakeAi([$this->candidate('High', 'https://high.ug', 85)]);
        $this->actingAs($this->admin);

        $this->post(route('prospects.presets.generate'))->assertRedirect(route('prospects.index'));
        $this->post(route('prospects.presets.generate'));
        $this->assertSame(['Freight Kampala', 'Mine', 'NGOs'], ProspectSearchPreset::orderBy('name')->pluck('name')->all());

        $freight = ProspectSearchPreset::where('name', 'Freight Kampala')->first();
        $this->app->make(ProspectSearch::class)->run($this->admin, 'ignored', $freight);

        $run = ProspectSearchRun::firstOrFail();
        $this->assertSame([$freight->id, $freight->focus], [$run->preset_id, $run->focus]);
        $this->get(route('prospects.index'))->assertOk()->assertSee('Freight Kampala')->assertSee('1 added, 0 rejected')->assertSee('Never ran');

        $this->delete(route('prospects.presets.destroy', $freight));
        $this->assertNull($run->fresh()->preset_id);
        $this->assertSame(2, ProspectSearchPreset::count());
    }

    public function test_the_tool_accepts_a_preset_by_name_and_refuses_an_unknown_one(): void
    {
        ProspectProfile::factory()->create(['user_id' => $this->admin->id]);
        ProspectSearchPreset::factory()->create(['user_id' => $this->admin->id, 'name' => 'NGOs', 'focus' => 'NGOs in Kampala']);
        $this->fakeAi();
        Sanctum::actingAs($this->admin);

        $this->assertFalse($this->callTool('search-prospects-tool', ['preset' => 'ngos'])['error']);
        $this->assertTrue($this->callTool('search-prospects-tool', ['preset' => 'Nope'])['error']);
        $this->assertSame('NGOs in Kampala', ProspectSearchRun::firstOrFail()->focus);
    }

    public function test_a_search_without_an_ideal_client_is_refused_and_reported(): void
    {
        $this->fakeAi([$this->candidate('Nobody', 'nobody.ug', 90)]);

        $this->assertSame([], $this->app->make(ProspectSearch::class)->run($this->admin, null));
        $this->assertSame(0, Prospect::count());
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Describe the ideal client first'));

        Sanctum::actingAs($this->admin);
        $this->assertTrue($this->callTool('search-prospects-tool')['error']);
    }

    public function test_tools_add_update_and_list_prospects(): void
    {
        Sanctum::actingAs($this->admin);

        $added = $this->callTool('add-prospect-tool', ['name' => 'Kampala Freight', 'website' => 'https://www.kampalafreight.com/', 'fit_score' => 70]);
        $this->assertFalse($added['error']);
        $this->assertSame('manual', $added['data']['source']);
        $this->assertSame('kampalafreight.com', Prospect::first()->domain);
        $this->assertTrue($this->callTool('add-prospect-tool', ['name' => 'Same company', 'website' => 'kampalafreight.com'])['error']);

        $id = $added['data']['id'];
        $this->callTool('update-prospect-tool', ['id' => $id, 'status' => 'contacted', 'notes' => 'Sent on LinkedIn']);
        $prospect = Prospect::find($id);
        $this->assertSame(['contacted', 'Sent on LinkedIn'], [$prospect->status, $prospect->notes]);
        $this->assertNotNull($prospect->last_contacted_at);
        $this->assertTrue($this->callTool('update-prospect-tool', ['id' => $id, 'status' => 'won'])['error']);

        $this->assertFalse($this->callTool('update-prospect-tool', ['id' => $id, 'solution' => 'payments'])['error']);
        $this->assertSame('payments', Prospect::find($id)->solution);
        $this->assertTrue($this->callTool('update-prospect-tool', ['id' => $id, 'solution' => 'mobile-money'])['error']);

        $this->assertCount(0, $this->callTool('list-prospects-tool', ['status' => 'new'])['data']['prospects']);
        $this->assertCount(1, $this->callTool('list-prospects-tool', ['min_score' => 60])['data']['prospects']);
    }

    public function test_the_profile_decides_whether_a_search_may_start(): void
    {
        Sanctum::actingAs($this->admin);

        $this->assertFalse($this->callTool('list-prospects-tool')['data']['profile']['ready_to_search']);

        $profile = $this->callTool('update-prospect-profile-tool', ['ideal_client' => 'NGOs in Kampala', 'exclusions' => 'Banks'])['data'];

        $this->assertTrue($profile['ready_to_search']);
        $this->assertStringContainsString('digital business card', $profile['services']);
    }

    public function test_converting_a_prospect_makes_a_client_once(): void
    {
        Sanctum::actingAs($this->admin);
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Kampala Freight', 'country' => 'UG', 'contact_email' => 'info@kampalafreight.com']);

        $this->assertTrue($this->callTool('convert-prospect-tool', ['id' => $prospect->id, 'rate' => 'abc'])['error']);
        $this->assertSame(0, Client::count());

        $this->assertFalse($this->callTool('convert-prospect-tool', ['id' => $prospect->id, 'rate' => '85,00'])['error']);
        $client = Client::first();
        $this->assertSame(['Kampala Freight', 8500, 'info@kampalafreight.com'], [$client->name, $client->rate, $client->email]);
        $this->assertSame(['won', $client->id], [$prospect->refresh()->status, $prospect->client_id]);

        $this->assertTrue($this->callTool('convert-prospect-tool', ['id' => $prospect->id, 'rate' => '85,00'])['error']);
        $this->assertSame(1, Client::count());
    }

    public function test_a_new_draft_replaces_the_old_one_and_a_failure_keeps_it(): void
    {
        Sanctum::actingAs($this->admin);
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Kampala Freight', 'outreach_subject' => 'Old subject', 'outreach_draft' => 'Old']);

        $this->fakeAi();
        $this->callTool('draft-prospect-outreach-tool', ['id' => $prospect->id]);
        $this->assertSame(['Records for Kampala Freight', 'Hello from verbeek.ug'], [$prospect->refresh()->outreach_subject, $prospect->outreach_draft]);

        $this->fakeAi(draft: null);
        $this->assertTrue($this->callTool('draft-prospect-outreach-tool', ['id' => $prospect->id])['error']);
        $this->assertSame(['Records for Kampala Freight', 'Hello from verbeek.ug'], [$prospect->refresh()->outreach_subject, $prospect->outreach_draft]);
    }

    public function test_deleting_a_prospect_keeps_the_client_made_from_it(): void
    {
        Sanctum::actingAs($this->admin);
        $client = Client::factory()->create(['user_id' => $this->admin->id]);
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'client_id' => $client->id]);

        $this->callTool('delete-prospect-tool', ['id' => $prospect->id]);

        $this->assertSame([0, 1], [Prospect::count(), Client::count()]);
    }

    public function test_only_admins_reach_the_prospects(): void
    {
        $member = User::factory()->create();
        $prospect = Prospect::factory()->create(['user_id' => $member->id]);

        $this->actingAs($member)->get(route('prospects.index'))->assertForbidden();
        $this->actingAs($member)->get(route('prospects.show', $prospect))->assertForbidden();
        Sanctum::actingAs($member);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->assertDontSee('list-prospects-tool');
    }

    public function test_an_admin_does_not_see_the_prospects_of_another_user(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $theirs = Prospect::factory()->create(['user_id' => $other->id, 'name' => 'Theirs Ltd']);
        Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Mine Ltd']);

        $this->actingAs($this->admin)->get(route('prospects.index'))->assertSee('Mine Ltd')->assertDontSee('Theirs Ltd');
        $this->actingAs($this->admin)->get(route('prospects.show', $theirs))->assertNotFound();
    }

    public function test_the_pages_save_a_status_a_profile_and_a_conversion(): void
    {
        $this->fakeAi();
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Kampala Freight']);

        $this->actingAs($this->admin)->get(route('prospects.index'))->assertOk()->assertSee('Kampala Freight')->assertSee('describe the ideal client');
        $this->put(route('prospects.profile'), ['ideal_client' => 'NGOs'])->assertRedirect();
        $this->assertTrue(ProspectProfile::first()->isComplete());

        $this->put(route('prospects.update', $prospect), ['status' => 'contacted', 'notes' => 'Sent', 'outreach_subject' => 'Subject', 'outreach_draft' => 'Hi'])->assertRedirect();
        $this->assertSame(['contacted', 'Subject', 'Hi'], [$prospect->refresh()->status, $prospect->outreach_subject, $prospect->outreach_draft]);
        $this->put(route('prospects.update', $prospect), ['status' => 'won'])->assertSessionHasErrors('status');

        $this->post(route('prospects.draft', $prospect))->assertRedirect();
        $this->assertSame(['Records for Kampala Freight', 'Hello from verbeek.ug'], [$prospect->refresh()->outreach_subject, $prospect->outreach_draft]);
        $this->get(route('prospects.show', $prospect))->assertSee('Records for Kampala Freight')->assertSee('Copy subject');

        $this->post(route('prospects.convert', $prospect), ['rate' => 'x'])->assertSessionHasErrors('rate');
        $this->post(route('prospects.convert', $prospect), ['rate' => '90'])->assertRedirect();
        $this->assertSame([9000, 'won'], [Client::first()->rate, $prospect->refresh()->status]);
    }

    public function test_dragging_a_card_moves_the_prospect_to_another_stage_but_never_to_or_from_won(): void
    {
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'status' => 'new']);
        $this->actingAs($this->admin);

        $this->postJson(route('prospects.move', $prospect), ['status' => 'contacted'])->assertOk()->assertJson(['status' => 'contacted']);
        $this->assertSame('contacted', $prospect->refresh()->status);
        $this->assertNotNull($prospect->last_contacted_at);

        $this->postJson(route('prospects.move', $prospect), ['status' => 'won'])->assertUnprocessable();

        $prospect->update(['status' => 'won']);
        $this->postJson(route('prospects.move', $prospect), ['status' => 'lost'])->assertUnprocessable();
        $this->assertSame('won', $prospect->refresh()->status);
    }

    public function test_the_board_shows_every_prospect_in_the_column_of_its_stage(): void
    {
        Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Replied Ltd', 'status' => 'replied']);

        $this->actingAs($this->admin)->get(route('prospects.index'))
            ->assertOk()
            ->assertSeeInOrder(['data-column="replied"', 'Replied Ltd', 'data-column="won"'])
            ->assertSee('data-prospect-filter', false);
    }

    public function test_the_website_and_source_open_in_a_new_tab_whatever_was_stored(): void
    {
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'website' => 'kampalafreight.com', 'source_url' => 'javascript:alert(1)']);

        $page = $this->actingAs($this->admin)->get(route('prospects.show', $prospect));

        $page->assertSee('<a href="https://kampalafreight.com" target="_blank" rel="noopener noreferrer"', false);
        $page->assertSee('href="https://javascript:alert(1)"', false);
        $page->assertDontSee('href="javascript:', false);
    }

    public function test_the_tools_keep_an_email_and_linkedin_addresses_and_refuse_other_links(): void
    {
        Sanctum::actingAs($this->admin);

        $added = $this->callTool('add-prospect-tool', ['name' => 'Kampala Freight', 'contact_email' => 'info@kampalafreight.com', 'contact_linkedin' => 'https://www.linkedin.com/in/jane-doe', 'company_linkedin' => 'linkedin.com/company/kampala-freight']);
        $this->assertFalse($added['error']);
        $this->assertSame('https://www.linkedin.com/in/jane-doe', $added['data']['contact_linkedin']);
        $this->assertSame('linkedin.com/company/kampala-freight', $added['data']['company_linkedin']);

        $this->assertTrue($this->callTool('update-prospect-tool', ['id' => $added['data']['id'], 'contact_linkedin' => 'https://evil.example/linkedin.com/in/jane'])['error']);
        $this->assertSame('https://www.linkedin.com/in/jane-doe', Prospect::first()->contact_linkedin);
    }

    public function test_the_page_shows_and_saves_the_email_and_linkedin_links(): void
    {
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'contact_email' => 'info@kampalafreight.com', 'contact_linkedin' => 'linkedin.com/in/jane-doe']);

        $page = $this->actingAs($this->admin)->get(route('prospects.show', $prospect));
        $page->assertSee('href="mailto:info@kampalafreight.com"', false);
        $page->assertSee('<a href="https://linkedin.com/in/jane-doe" target="_blank" rel="noopener noreferrer"', false);

        $this->put(route('prospects.update', $prospect), ['status' => 'new', 'contact_email' => 'jane@kampalafreight.com', 'contact_linkedin' => '', 'company_linkedin' => 'https://www.linkedin.com/company/kampala-freight'])->assertSessionDoesntHaveErrors();
        $prospect->refresh();
        $this->assertSame(['jane@kampalafreight.com', null, 'https://www.linkedin.com/company/kampala-freight'], [$prospect->contact_email, $prospect->contact_linkedin, $prospect->company_linkedin]);

        $this->put(route('prospects.update', $prospect), ['status' => 'new', 'contact_linkedin' => 'https://example.com/in/jane'])->assertSessionHasErrors('contact_linkedin');
    }

    public function test_the_tools_log_messages_with_their_channel_and_show_them_on_the_prospect(): void
    {
        Sanctum::actingAs($this->admin);
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id]);

        $sent = $this->callTool('log-prospect-message-tool', ['prospect_id' => $prospect->id, 'direction' => 'sent', 'channel' => 'linkedin', 'body' => 'Hi Jane', 'occurred_at' => '2026-12-01T09:00:00+00:00']);
        $this->assertFalse($sent['error']);
        $this->assertSame(['sent', 'linkedin'], [$sent['data']['direction'], $sent['data']['channel']]);
        $this->assertSame('2026-12-01', $prospect->fresh()->last_contacted_at->toDateString());
        $this->assertSame('new', $prospect->fresh()->status);

        $this->callTool('log-prospect-message-tool', ['prospect_id' => $prospect->id, 'direction' => 'received', 'channel' => 'email', 'subject' => 'Re: hello', 'body' => 'Tell me more']);
        $this->assertSame('2026-12-01', $prospect->fresh()->last_contacted_at->toDateString());

        $messages = $this->callTool('get-prospect-tool', ['id' => $prospect->id])['data']['messages'];
        $this->assertSame(['received', 'sent'], array_column($messages, 'direction'));

        $listed = $this->callTool('list-prospect-messages-tool', ['channel' => 'linkedin'])['data']['messages'];
        $this->assertSame([[$prospect->name, 'linkedin']], array_map(fn (array $message) => [$message['prospect'], $message['channel']], $listed));
        $this->assertCount(2, $this->callTool('list-prospect-messages-tool', ['prospect_id' => $prospect->id])['data']['messages']);

        $this->assertTrue($this->callTool('log-prospect-message-tool', ['prospect_id' => $prospect->id, 'direction' => 'sent', 'channel' => 'carrier-pigeon', 'body' => 'x'])['error']);
        $this->assertTrue($this->callTool('log-prospect-message-tool', ['prospect_id' => 999, 'direction' => 'sent', 'channel' => 'email', 'body' => 'x'])['error']);

        $edited = $this->callTool('update-prospect-message-tool', ['id' => $messages[1]['id'], 'channel' => 'whatsapp', 'body' => 'Hi Jane, quick note']);
        $this->assertSame(['whatsapp', 'Hi Jane, quick note', 'sent'], [$edited['data']['channel'], $edited['data']['body'], $edited['data']['direction']]);
        $this->assertTrue($this->callTool('update-prospect-message-tool', ['id' => $messages[1]['id'], 'channel' => 'pigeon'])['error']);
        $this->assertTrue($this->callTool('update-prospect-message-tool', ['id' => 999, 'body' => 'x'])['error']);

        $this->assertFalse($this->callTool('delete-prospect-message-tool', ['id' => $messages[0]['id']])['error']);
        $this->assertSame(1, ProspectMessage::count());
    }

    public function test_the_page_logs_and_removes_messages_and_shows_the_channel(): void
    {
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id]);
        $other = Prospect::factory()->create(['user_id' => $this->admin->id]);

        $this->actingAs($this->admin)->post(route('prospects.messages.store', $prospect), ['direction' => 'sent', 'channel' => 'whatsapp', 'body' => 'Hello there', 'occurred_at' => ''])->assertSessionDoesntHaveErrors();
        $message = $prospect->messages()->firstOrFail();
        $this->assertSame('whatsapp', $message->channel);
        $this->assertNotNull($message->prospect->last_contacted_at);

        $this->get(route('prospects.show', $prospect))->assertSee('→ Sent', false)->assertSee('WhatsApp')->assertSee('Hello there');
        $this->post(route('prospects.messages.store', $prospect), ['direction' => 'sent', 'channel' => 'nowhere', 'body' => 'x'])->assertSessionHasErrors('channel');

        $when = $message->occurred_at->toDateTimeString();
        $this->put(route('prospects.messages.update', [$prospect, $message]), ['direction' => 'received', 'channel' => 'sms', 'body' => 'Edited text', 'occurred_at' => ''])->assertSessionDoesntHaveErrors();
        $message->refresh();
        $this->assertSame(['received', 'sms', 'Edited text', $when], [$message->direction, $message->channel, $message->body, $message->occurred_at->toDateTimeString()]);
        $this->put(route('prospects.messages.update', [$prospect, $message]), ['direction' => 'sent', 'channel' => 'sms', 'body' => ''])->assertSessionHasErrors('body');
        $this->put(route('prospects.messages.update', [$other, $message]), ['direction' => 'sent', 'channel' => 'sms', 'body' => 'x'])->assertNotFound();

        $this->delete(route('prospects.messages.destroy', [$other, $message]))->assertNotFound();
        $this->delete(route('prospects.messages.destroy', [$prospect, $message]))->assertRedirect();
        $this->assertSame(0, ProspectMessage::count());
    }

    public function test_contacting_a_prospect_sets_one_follow_up_reminder_that_moves_with_the_next_contact(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(11, 0));
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'name' => 'Precision Dental', 'status' => 'qualified']);

        $this->actingAs($this->admin)->put(route('prospects.update', $prospect), ['status' => 'contacted'])->assertRedirect();

        $reminder = Reminder::withoutGlobalScopes()->where('prospect_id', $prospect->id)->sole();
        $this->assertSame('Follow up with Precision Dental', $reminder->title);
        $this->assertSame('2026-12-17 09:00', $reminder->due_at->format('Y-m-d H:i'));
        $this->assertSame($this->admin->id, $reminder->user_id);

        $this->travelTo(now()->addDays(3));
        $this->actingAs($this->admin)->post(route('prospects.messages.store', $prospect), ['direction' => 'sent', 'channel' => 'whatsapp', 'body' => 'Nudge'])->assertRedirect();

        $reminder = Reminder::withoutGlobalScopes()->where('prospect_id', $prospect->id)->sole();
        $this->assertSame('2026-12-20 09:00', $reminder->due_at->format('Y-m-d H:i'));
    }

    public function test_a_reply_or_a_closed_prospect_finishes_the_follow_up(): void
    {
        $prospect = Prospect::factory()->create(['user_id' => $this->admin->id, 'status' => 'contacted']);
        $prospect->update(['last_contacted_at' => now()]);
        $other = Prospect::factory()->create(['user_id' => $this->admin->id, 'status' => 'contacted']);
        $other->update(['last_contacted_at' => now()]);
        $this->assertSame(2, Reminder::withoutGlobalScopes()->open()->count());

        $this->actingAs($this->admin)->post(route('prospects.messages.store', $prospect), ['direction' => 'received', 'channel' => 'email', 'body' => 'Sounds good'])->assertRedirect();
        $this->assertSame(0, Reminder::withoutGlobalScopes()->where('prospect_id', $prospect->id)->open()->count());

        $other->update(['status' => 'lost']);
        $this->assertSame(0, Reminder::withoutGlobalScopes()->open()->count());
    }

    public function test_a_prospect_that_was_never_contacted_gets_no_follow_up(): void
    {
        Prospect::factory()->create(['user_id' => $this->admin->id, 'status' => 'new']);

        $this->assertSame(0, Reminder::withoutGlobalScopes()->count());
    }

    public function test_admin_adds_a_prospect_by_hand(): void
    {
        $this->actingAs($this->admin)
            ->post(route('prospects.store'), ['name' => 'Acme Sacco', 'website' => 'https://www.acme.ug/about', 'country' => 'UG'])
            ->assertRedirect();

        $this->assertDatabaseHas('prospects', ['name' => 'Acme Sacco', 'domain' => 'acme.ug', 'status' => 'new', 'source' => 'manual']);
    }

    public function test_adding_a_prospect_with_a_known_website_is_refused(): void
    {
        Prospect::factory()->create(['user_id' => $this->admin->id, 'website' => 'acme.ug']);

        $this->actingAs($this->admin)
            ->post(route('prospects.store'), ['name' => 'Acme again', 'website' => 'www.acme.ug'])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('prospects', 1);
    }
}
