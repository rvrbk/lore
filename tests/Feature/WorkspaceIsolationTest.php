<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $ada;

    private User $ben;

    private Space $adaSpace;

    private Page $adaPage;

    private Task $adaTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ada = User::factory()->create();
        $this->ben = User::factory()->create();
        $this->adaSpace = Space::forceCreate(['name' => 'Ada Ops', 'workspace_id' => $this->ada->workspace_id]);
        $this->adaPage = $this->adaSpace->pages()->create(['title' => 'Ada runbook', 'body' => 'zebra secret']);
        $this->adaTask = Task::createAtBottom(['title' => 'Ada private card', 'workspace_id' => $this->ada->workspace_id]);
    }

    public function test_another_workspace_cannot_open_a_space_or_page(): void
    {
        $this->actingAs($this->ben);

        $this->get(route('spaces.show', $this->adaSpace))->assertNotFound();
        $this->get(route('pages.show', $this->adaPage))->assertNotFound();
    }

    public function test_another_workspace_does_not_see_the_cards_or_the_search_results(): void
    {
        $this->actingAs($this->ben);

        $this->get(route('tasks.index'))->assertOk()->assertDontSee('Ada private card');
        $this->get(route('search', ['q' => 'zebra']))->assertOk()->assertDontSee('Ada runbook');
        $this->getJson(route('palette'))->assertOk()->assertJsonMissing(['title' => 'Ada runbook']);
    }

    public function test_another_workspace_cannot_change_a_card(): void
    {
        $this->actingAs($this->ben)->delete(route('tasks.destroy', $this->adaTask))->assertNotFound();

        $this->assertNotNull($this->adaTask->fresh());
    }

    public function test_colleagues_in_one_workspace_share_spaces_pages_and_cards(): void
    {
        $colleague = User::factory()->inWorkspace($this->ada->workspace)->create();
        $this->actingAs($colleague);

        $this->get(route('pages.show', $this->adaPage))->assertOk()->assertSee('zebra secret');
        $this->get(route('tasks.index'))->assertSee('Ada private card');
    }

    public function test_the_mcp_server_only_shows_the_workspace_of_the_token(): void
    {
        Sanctum::actingAs($this->ben);

        $this->callTool('list-spaces-tool')->assertDontSee('ada-ops');
        $this->callTool('create-page-tool', ['space' => 'ada-ops', 'title' => 'Intruder'])->assertSee('No space with that slug.');
        $this->callTool('list-tasks-tool')->assertDontSee('Ada private card');

        Sanctum::actingAs($this->ada);

        $this->callTool('list-spaces-tool')->assertSee('ada-ops');
    }

    public function test_a_new_space_belongs_to_the_workspace_of_its_creator_and_may_share_a_name_with_another_workspaces_space(): void
    {
        $this->actingAs($this->ben)->post(route('spaces.store'), ['name' => 'Ada Ops'])->assertRedirect(route('spaces.show', 'ada-ops-2'));

        $this->assertSame($this->ben->workspace_id, Space::withoutGlobalScopes()->firstWhere('slug', 'ada-ops-2')->workspace_id);
    }

    public function test_a_page_belongs_to_the_workspace_of_its_space_whoever_creates_it(): void
    {
        $page = $this->adaSpace->pages()->create(['title' => 'Made by the system']);

        $this->assertSame($this->ada->workspace_id, $page->workspace_id);
    }

    public function test_a_repeating_card_stays_in_its_workspace(): void
    {
        $task = Task::createAtBottom(['title' => 'Backups', 'recurrence' => 'weekly', 'workspace_id' => $this->ada->workspace_id]);

        $task->moveTo('done', 0);

        $this->assertSame($this->ada->workspace_id, Task::withoutGlobalScopes()->where('status', 'todo')->firstWhere('title', 'Backups')->workspace_id);
    }

    public function test_the_morning_digest_only_counts_the_recipients_own_workspace(): void
    {
        $this->ada->forceFill(['telegram_chat_id' => '1', 'digest_subscribed' => true])->save();
        Task::createAtBottom(['title' => 'Ben overdue card', 'due_on' => today()->subDay(), 'workspace_id' => $this->ben->workspace_id]);
        Task::createAtBottom(['title' => 'Ada overdue card', 'due_on' => today()->subDay(), 'workspace_id' => $this->ada->workspace_id]);

        $this->artisan('lore:digest', ['--print' => true])
            ->expectsOutputToContain('Ada overdue card')
            ->doesntExpectOutputToContain('Ben overdue card')
            ->assertSuccessful();
    }

    public function test_a_workspace_stands_alone_when_it_has_no_other_members(): void
    {
        $this->assertSame(1, Workspace::find($this->ada->workspace_id)->users()->count());
    }

    /** @param  array<string, mixed>  $arguments */
    private function callTool(string $name, array $arguments = []): TestResponse
    {
        return $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }
}
