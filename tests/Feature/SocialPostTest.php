<?php

namespace Tests\Feature;

use App\Models\LinkedInConnection;
use App\Models\Reminder;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\SocialInfographic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialPostTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // A Monday, an hour before the posting time.
        $this->travelTo('2026-12-07 08:00:00');
        config([
            'services.telegram.token' => 'bot',
            'services.linkedin.client_id' => 'id',
            'services.linkedin.client_secret' => 'secret',
            'services.linkedin.post_times' => '09:00,18:00',
            'services.linkedin.pages' => ['crowded-airport' => '11', 'verbeek-ug' => '22', 'job-scout' => '33', 'flowline' => '44'],
        ]);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'telegram_chat_id' => '42']);
        Http::preventStrayRequests();
    }

    private function fakeServices(int $postStatus = 201): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true]),
            'api.linkedin.com/rest/images*' => Http::response(['value' => ['uploadUrl' => 'https://upload.linkedin.test/image', 'image' => 'urn:li:image:1']]),
            'upload.linkedin.test/*' => Http::response('', 201),
            'api.linkedin.com/rest/posts' => Http::response('', $postStatus, ['x-restli-id' => 'urn:li:share:9']),
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function socialPost(array $attributes = []): SocialPost
    {
        return SocialPost::factory()->create($attributes + ['user_id' => $this->admin->id]);
    }

    /** @return array<string, mixed> */
    private function graphic(): array
    {
        return SocialPost::factory()->make(['user_id' => $this->admin->id])->graphic;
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

    public function test_a_post_is_previewed_a_day_ahead_and_published_at_its_time(): void
    {
        $this->fakeServices();
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $post = $this->socialPost(['project' => 'verbeek-ug', 'body' => 'Stock (and sales) #Uganda', 'scheduled_at' => '2026-12-08 09:00:00']);

        $this->artisan('social:run');
        $this->assertNull($post->refresh()->previewed_at);

        $this->travelTo('2026-12-07 09:00:00');
        $this->artisan('social:run');
        $this->assertNotNull($post->refresh()->previewed_at);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'linkedin'));

        $this->travelTo('2026-12-08 09:00:00');
        $this->artisan('social:run');
        $this->artisan('social:run');

        $this->assertSame(['published', 'urn:li:share:9'], [$post->refresh()->status, $post->linkedin_urn]);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
            && $request['author'] === 'urn:li:organization:22'
            && $request['commentary'] === 'Stock \(and sales\) #Uganda'
            && $request['content']['media']['id'] === 'urn:li:image:1'
            && $request['content']['media']['altText'] !== '');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://upload.linkedin.test/image' && str_starts_with($request->body(), "\x89PNG"));
    }

    public function test_a_post_without_enough_notice_waits(): void
    {
        $this->fakeServices();
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $post = $this->socialPost(['scheduled_at' => now()]);

        $this->artisan('social:run');
        $this->travel(11)->hours();
        $this->artisan('social:run');
        $this->assertSame('queued', $post->refresh()->status);

        $this->travel(1)->hours();
        $this->artisan('social:run');
        $this->assertSame('published', $post->refresh()->status);
    }

    public function test_nothing_is_published_when_the_preview_cannot_be_sent(): void
    {
        $this->admin->update(['telegram_chat_id' => null]);
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $post = $this->socialPost(['scheduled_at' => now()]);

        $this->artisan('social:run');
        $this->travel(1)->days();
        $this->artisan('social:run');

        $this->assertSame('queued', $post->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_held_and_long_overdue_posts_do_not_go_out(): void
    {
        $this->fakeServices();
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $held = $this->socialPost(['status' => 'held', 'scheduled_at' => now(), 'previewed_at' => now()->subDay()]);
        $stale = $this->socialPost(['scheduled_at' => now()->subDays(4), 'previewed_at' => now()->subDays(5)]);

        $this->artisan('social:run');

        $this->assertSame(['held', 'held'], [$held->refresh()->status, $stale->refresh()->status]);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'linkedin'));
    }

    public function test_without_linkedin_a_due_post_is_handed_to_the_owner(): void
    {
        $this->fakeServices();
        $post = SocialPost::factory()->due()->create(['user_id' => $this->admin->id]);

        $this->artisan('social:run');

        $this->assertSame('handover', $post->refresh()->status);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'sendDocument'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'linkedin'));
    }

    public function test_a_rejected_post_is_not_retried(): void
    {
        $this->fakeServices(postStatus: 401);
        $connection = LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $post = SocialPost::factory()->due()->create(['user_id' => $this->admin->id]);

        $this->artisan('social:run');
        $this->artisan('social:run');

        $this->assertSame('failed', $post->refresh()->status);
        $this->assertTrue($connection->refresh()->needs_attention);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'));
    }

    public function test_the_owner_is_reminded_once_to_refill_and_to_reconnect(): void
    {
        $this->fakeServices();
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id, 'expires_at' => now()->addDays(5)]);
        $this->socialPost();

        $this->artisan('social:run');
        $this->artisan('social:run');

        $this->assertSame(['LinkedIn queue is running low', 'Reconnect LinkedIn'], Reminder::orderBy('title')->pluck('title')->all());
    }

    public function test_queued_posts_take_the_next_day_without_a_post(): void
    {
        Sanctum::actingAs($this->admin);
        $post = ['project' => 'crowded-airport', 'subject' => 'Finding coffee', 'body' => 'Where is the coffee?', 'graphic' => $this->graphic()];

        $first = $this->callTool('queue-social-post-tool', $post)['data'];
        $second = $this->callTool('queue-social-post-tool', ['project' => 'job-scout'] + $post)['data'];

        // Today is less than a day's notice away, and a slot holds one post whatever the project.
        $this->assertStringStartsWith('2026-12-08T09:00', $first['scheduled_at']);
        $this->assertStringStartsWith('2026-12-08T18:00', $second['scheduled_at']);
    }

    public function test_infographics_that_cannot_be_drawn_and_banned_phrases_are_refused(): void
    {
        Sanctum::actingAs($this->admin);
        $post = ['project' => 'job-scout', 'subject' => 'CVs', 'body' => 'A CV from your own facts.', 'graphic' => $this->graphic()];

        $this->assertTrue($this->callTool('queue-social-post-tool', ['body' => 'Tired of generic CVs?'] + $post)['error']);
        $this->assertTrue($this->callTool('queue-social-post-tool', ['graphic' => ['layout' => 'hub', 'icon' => 'globe'] + $this->graphic()] + $post)['error']);
        $this->assertTrue($this->callTool('queue-social-post-tool', ['graphic' => ['items' => [['icon' => 'unicorn', 'label' => 'a'], ['icon' => 'check', 'label' => 'b']]] + $this->graphic()] + $post)['error']);
        $this->assertSame(0, SocialPost::count());
    }

    public function test_editing_a_post_sends_a_new_preview(): void
    {
        Sanctum::actingAs($this->admin);
        $post = $this->socialPost(['previewed_at' => now()]);

        $this->callTool('update-social-post-tool', ['id' => $post->id, 'body' => 'A better text']);

        $this->assertNull($post->refresh()->previewed_at);
    }

    public function test_only_admins_reach_the_posts(): void
    {
        $member = User::factory()->create();
        $post = $this->socialPost();

        $this->actingAs($member)->get(route('social.index'))->assertForbidden();
        Sanctum::actingAs($member);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->assertDontSee('list-social-posts-tool');
        $this->assertSame('queued', $post->refresh()->status);
    }

    public function test_a_post_comes_with_a_signed_link_to_download_its_infographic(): void
    {
        Sanctum::actingAs($this->admin);
        $post = $this->socialPost();

        $url = $this->callTool('get-social-post-tool', ['id' => $post->id])['data']['download_url'];
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'attachment; filename="'.$post->filename().'"');

        $this->get(str_replace('/'.$post->id.'/', '/'.($post->id + 1).'/', $url))->assertForbidden();
        $this->assertTrue($this->callTool('get-social-post-tool', ['id' => $post->id + 99])['error']);
    }

    public function test_the_queue_page_holds_a_post_and_shows_its_infographic(): void
    {
        $post = $this->socialPost();

        $this->actingAs($this->admin)->get(route('social.index'))->assertOk()->assertSee($post->subject);
        $this->get(route('social.edit', $post))->assertOk();
        $this->get(route('social.image', $post))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post(route('social.status', $post), ['status' => 'held'])->assertRedirect();

        $this->assertSame('held', $post->refresh()->status);
    }

    public function test_the_infographic_can_be_saved_from_the_queue_and_the_edit_page(): void
    {
        $post = $this->socialPost();
        $link = 'download="'.$post->filename().'"';

        $this->actingAs($this->admin)->get(route('social.index'))->assertSee('Save image')->assertSee($link, false);
        $this->get(route('social.edit', $post))->assertSee('Save image')->assertSee($link, false);
    }

    public function test_the_text_can_be_copied_with_its_line_breaks(): void
    {
        $post = $this->socialPost(['body' => "First line\n\nSecond <line>"]);
        $button = "data-copy-paragraphs data-copy-value=\"First line\n\nSecond &lt;line&gt;\"";

        $this->actingAs($this->admin)->get(route('social.index'))
            ->assertSee($button, false)
            ->assertSee("First line<br />\n<br />\nSecond &lt;line&gt;", false);
        $this->get(route('social.edit', $post))->assertSee($button, false);
    }

    public function test_a_queued_post_marked_as_posted_by_hand_is_not_published_again(): void
    {
        $this->fakeServices();
        LinkedInConnection::factory()->create(['user_id' => $this->admin->id]);
        $post = SocialPost::factory()->due()->create(['user_id' => $this->admin->id]);

        $this->actingAs($this->admin)->get(route('social.edit', $post))->assertSee('Mark as posted');
        $this->post(route('social.status', $post), ['status' => 'published'])->assertRedirect();
        $this->artisan('social:run');

        $this->assertSame('published', $post->refresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'linkedin'));
    }

    public function test_connecting_stores_the_token_only_for_a_matching_state(): void
    {
        Http::fake(['www.linkedin.com/*' => Http::response(['access_token' => 'token', 'expires_in' => 5184000])]);

        $this->actingAs($this->admin)->post(route('social.linkedin.connect'))->assertRedirectContains('w_organization_social');
        $this->get(route('social.linkedin.callback', ['code' => 'c', 'state' => 'wrong']))->assertSessionHasErrors('linkedin');
        $this->assertSame(0, LinkedInConnection::count());

        $this->post(route('social.linkedin.connect'));
        $this->get(route('social.linkedin.callback', ['code' => 'c', 'state' => session('linkedin-oauth-state')]))->assertRedirect(route('social.index'));

        $this->assertSame('token', LinkedInConnection::sole()->access_token);
    }

    public function test_a_refused_connection_shows_linkedins_reason(): void
    {
        $this->actingAs($this->admin)
            ->get(route('social.linkedin.callback', ['error' => 'unauthorized_scope_error', 'error_description' => 'Scope is not authorized']))
            ->assertSessionHasErrors(['linkedin' => 'LinkedIn was not connected. LinkedIn said: Scope is not authorized']);
    }

    public function test_an_arena_post_needs_two_known_showdown_characters(): void
    {
        $arena = fn (array $fighters) => ['layout' => 'arena', 'kicker' => 'Showdown', 'title' => 'Title', 'takeaway' => 'Takeaway', 'fighters' => $fighters];
        $fighter = fn (string $character, int $hp = 80) => ['name' => $character, 'character' => $character, 'hp' => $hp];

        $this->assertFalse(validator(['graphic' => $arena([$fighter('Batman'), $fighter('Gandalf')])], SocialInfographic::rules('arena'))->fails());
        $this->assertTrue(validator(['graphic' => $arena([$fighter('Batman')])], SocialInfographic::rules('arena'))->fails());
        $this->assertTrue(validator(['graphic' => $arena([$fighter('Batman'), $fighter('Nobody Real')])], SocialInfographic::rules('arena'))->fails());
        $this->assertTrue(validator(['graphic' => $arena([$fighter('Batman'), $fighter('Gandalf', 140)])], SocialInfographic::rules('arena'))->fails());
    }

    public function test_every_showdown_character_has_both_portraits(): void
    {
        $this->assertGreaterThanOrEqual(60, count(glob(resource_path('images/showdown/*-a.png'))));
        $this->assertSame(count(glob(resource_path('images/showdown/*-a.png'))), count(glob(resource_path('images/showdown/*-b.png'))));
    }

    public function test_every_layout_draws_a_portrait_image(): void
    {
        $item = ['icon' => 'check', 'status' => 'ok', 'label' => str_repeat('Long words ', 3), 'detail' => str_repeat('More words ', 6)];
        $side = ['heading' => 'Before', 'items' => array_fill(0, 4, $item)];

        foreach (SocialInfographic::LAYOUTS as $layout => [, $max]) {
            $post = SocialPost::factory()->make(['user_id' => $this->admin->id, 'graphic' => [
                'layout' => $layout, 'kicker' => 'Kicker', 'title' => 'Title', 'takeaway' => 'Takeaway', 'icon' => 'globe',
                'items' => array_fill(0, $max, $item), 'left' => $side, 'right' => $side,
                'banner' => 'Killer instinct',
                'fighters' => [
                    ['name' => 'Batman', 'character' => 'Batman', 'hp' => 100, 'detail' => 'Might 8, Wit 8, Charm 1, Finisher'],
                    ['name' => 'Gandalf', 'character' => 'Gandalf', 'hp' => 0, 'detail' => 'Might 7, Wit 8, Charm 2, Finisher'],
                ],
            ]]);

            [$width, $height] = getimagesizefromstring(app(SocialInfographic::class)->render($post));

            $this->assertSame([1080, 1350], [$width, $height], $layout);
        }
    }

    public function test_a_post_can_be_queued_for_flowline_and_moved_to_it(): void
    {
        Sanctum::actingAs($this->admin);
        $post = ['project' => 'verbeek-ug', 'subject' => 'Preview', 'body' => 'Walk through a flow before anyone dials.', 'graphic' => $this->graphic()];
        $queued = $this->callTool('queue-social-post-tool', $post)['data'];

        $moved = $this->callTool('update-social-post-tool', ['id' => $queued['id'], 'project' => 'flowline']);

        $this->assertFalse($moved['error']);
        $this->assertSame('flowline', $moved['data']['project']);
        $this->assertSame('flowline', SocialPost::findOrFail($queued['id'])->project);
        $this->assertTrue($this->callTool('update-social-post-tool', ['id' => $queued['id'], 'project' => 'nope'])['error']);
        $this->assertSame('flowline.africa', SocialPost::findOrFail($queued['id'])->style()->domain());
    }

    public function test_every_project_renders_with_its_own_fonts_and_logo(): void
    {
        foreach (SocialPost::PROJECTS as $project) {
            $style = SocialPost::factory()->make(['project' => $project])->style();

            foreach (array_unique($style->fonts()) as $folder) {
                $this->assertNotEmpty(glob(resource_path("fonts/{$folder}/*-Bold.ttf")), "{$project} has no bold font in {$folder}");
            }
            $this->assertFileExists(resource_path("images/pdf/{$style->value}.png"));

            $post = SocialPost::factory()->make(['project' => $project, 'graphic' => $this->graphic()]);
            $this->assertStringStartsWith("\x89PNG", app(SocialInfographic::class)->render($post));
        }
    }
}
