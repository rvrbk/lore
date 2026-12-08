<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Connecting claude.ai: it registers itself, the user signs in and allows it, and it gets a token for /mcp/lore. */
class McpOAuthTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_an_unknown_caller_is_told_where_to_sign_in(): void
    {
        $this->listTools(null)->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/lore').'"');
        $this->listTools('not-a-token')->assertUnauthorized();

        $this->getJson('/.well-known/oauth-protected-resource/mcp/lore')->assertOk()->assertJsonPath('resource', url('/mcp/lore'));
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('token_endpoint', url('/oauth/token'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'));
    }

    public function test_only_claude_can_register_as_an_app(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Evil', 'redirect_uris' => ['https://claude.ai.evil.example/callback']])
            ->assertBadRequest()->assertJsonPath('error', 'invalid_redirect_uri');

        $this->assertDatabaseCount('oauth_clients', 0);
    }

    public function test_letting_an_app_in_needs_a_sign_in_and_the_password(): void
    {
        $url = $this->authorizeUrl($this->register(), Str::random(64));

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->user)->get($url)->assertRedirect(route('password.confirm'));
    }

    public function test_an_allowed_app_can_use_the_server_until_it_is_disconnected(): void
    {
        $client = $this->register();
        $verifier = Str::random(64);

        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get($this->authorizeUrl($client, $verifier))->assertOk()->assertSee('Allow Claude into your Lore?');
        $callback = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK, $callback);
        parse_str((string) parse_url($callback, PHP_URL_QUERY), $query);

        $this->signOut();
        $tokens = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client,
            'redirect_uri' => self::CALLBACK,
            'code' => $query['code'],
            'code_verifier' => $verifier,
        ])->assertOk()->json();

        $this->listTools($tokens['access_token'])->assertOk()->assertJsonPath('result.tools.0.name', fn (string $name) => $name !== '');

        $this->signOut();
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('settings.mcp'))->assertOk()->assertSee('claude.ai · last signed in');
        $this->delete(route('settings.mcp.disconnect', $client))->assertRedirect(route('settings.mcp'));
        $this->get(route('settings.mcp'))->assertSee('No apps connected.');

        $this->signOut();
        $this->listTools($tokens['access_token'])->assertUnauthorized();
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $tokens['refresh_token']])
            ->assertBadRequest();
    }

    public function test_a_token_made_in_settings_still_works(): void
    {
        $this->listTools($this->user->createToken('Claude Code')->plainTextToken)->assertOk();
    }

    private function register(): string
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::CALLBACK]])
            ->assertCreated()->json('client_id');
    }

    private function authorizeUrl(string $client, string $verifier): string
    {
        return '/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $client,
            'redirect_uri' => self::CALLBACK,
            'scope' => 'mcp:use',
            'state' => 'xyz',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /** The next request is the app's own, with no browser session behind it. */
    private function signOut(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function listTools(?string $token): TestResponse
    {
        $this->signOut();

        return $this->withHeaders(['Authorization' => $token === null ? '' : 'Bearer '.$token])
            ->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
    }
}
