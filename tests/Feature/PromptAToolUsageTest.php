<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PromptAToolUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_analytics_page_shows_prompt_a_tool_usage(): void
    {
        config(['services.prompt_a_tool' => ['url' => 'https://prompt-a-tool.test', 'token' => 'secret']]);
        Cache::flush();
        Http::fake(['prompt-a-tool.test/*' => Http::response(['days' => 30, 'rows' => [
            ['day' => today()->toDateString(), 'kind' => 'prompts', 'source' => 'web', 'count' => 7],
            ['day' => today()->toDateString(), 'kind' => 'prompts', 'source' => 'mcp', 'count' => 2],
            ['day' => today()->subDay()->toDateString(), 'kind' => 'questions', 'source' => 'web', 'count' => 4],
        ], 'accounts' => [
            ['name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'last_active' => now()->subHours(2)->toIso8601String(), 'generations' => 3, 'mcp' => true],
        ]])]);
        $this->actingAs(User::factory()->create());

        $this->get(route('analytics.index'))->assertOk()
            ->assertSee('Prompt a Tool usage')
            ->assertSee('Active accounts')
            ->assertSee('Ada Lovelace')
            ->assertSee('ada@example.test')
            ->assertSee('3 saved generations · MCP')
            ->assertSee('Prompt a Tool AI calls per day')
            ->assertSeeInOrder(['13', 'Total calls'])
            ->assertSeeInOrder(['9', 'Prompt sets'])
            ->assertSeeInOrder(['4', 'Follow-up questions'])
            ->assertSeeInOrder(['2', 'Via MCP']);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret') && str_ends_with($request->url(), '/integrations/lore/usage'));
    }

    public function test_an_unconfigured_connection_explains_how_to_set_it_up(): void
    {
        config(['services.prompt_a_tool' => ['url' => null, 'token' => null]]);
        Cache::flush();
        $this->actingAs(User::factory()->create());

        $this->get(route('analytics.index'))->assertOk()->assertSee('Set PROMPT_A_TOOL_URL');
    }

    public function test_a_failing_prompt_a_tool_hides_the_numbers_without_breaking_the_page(): void
    {
        config(['services.prompt_a_tool' => ['url' => 'https://prompt-a-tool.test', 'token' => 'secret']]);
        Cache::flush();
        Http::fake(['prompt-a-tool.test/*' => Http::response('nope', 500)]);
        $this->actingAs(User::factory()->create());

        $this->get(route('analytics.index'))->assertOk()
            ->assertSee('Prompt a Tool did not answer')
            ->assertDontSee('Total calls');
    }

    public function test_a_failure_is_not_remembered_once_prompt_a_tool_answers_again(): void
    {
        config(['services.prompt_a_tool' => ['url' => 'https://prompt-a-tool.test', 'token' => 'secret']]);
        Cache::flush();
        $this->actingAs(User::factory()->create());

        Http::fake(['prompt-a-tool.test/*' => Http::sequence()
            ->push('nope', 401)
            ->push(['days' => 30, 'rows' => []])]);

        $this->get(route('analytics.index'))->assertSee('Prompt a Tool did not answer');
        $this->get(route('analytics.index'))->assertSee('Total calls')->assertDontSee('did not answer');
    }

    public function test_an_older_prompt_a_tool_without_accounts_still_shows_the_numbers(): void
    {
        config(['services.prompt_a_tool' => ['url' => 'https://prompt-a-tool.test', 'token' => 'secret']]);
        Cache::flush();
        Http::fake(['prompt-a-tool.test/*' => Http::response(['days' => 30, 'rows' => []])]);
        $this->actingAs(User::factory()->create());

        $this->get(route('analytics.index'))->assertOk()
            ->assertSee('Total calls')
            ->assertSee('No signed-in account has been active yet.');
    }
}
