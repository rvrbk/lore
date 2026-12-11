<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Scopes\VisiblePageScope;
use App\Models\Space;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivatePageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private Space $space;

    private Page $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $workspace = Workspace::factory()->create();
        $this->owner = User::factory()->inWorkspace($workspace)->create();
        $this->other = User::factory()->inWorkspace($workspace)->create();
        $this->space = Space::forceCreate(['name' => 'Ops', 'workspace_id' => $workspace->id]);
        $this->actingAs($this->owner)->post(route('pages.store', $this->space), ['title' => 'Salary talks', 'body' => 'zebra figures', 'tags' => 'payroll', 'is_private' => '1']);
        $this->secret = Page::withoutGlobalScope(VisiblePageScope::class)->sole();
    }

    public function test_the_creator_sees_their_private_page(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('pages.show', $this->secret))->assertOk()->assertSee('zebra figures')->assertSee('Private');
        $this->get(route('spaces.show', $this->space))->assertSee('Salary talks');
    }

    public function test_another_user_cannot_open_change_or_find_a_private_page(): void
    {
        $this->actingAs($this->other);

        $this->get(route('pages.show', $this->secret))->assertNotFound();
        $this->get(route('pages.history', $this->secret))->assertNotFound();
        $this->get(route('pages.pdf', $this->secret))->assertNotFound();
        $this->put(route('pages.update', $this->secret), ['title' => 'Mine now'])->assertNotFound();
        $this->delete(route('pages.destroy', $this->secret))->assertNotFound();
        $this->get(route('spaces.show', $this->space))->assertDontSee('Salary talks');
        $this->get(route('search', ['q' => 'zebra']))->assertDontSee('Salary talks');
        $this->get(route('tags.index'))->assertDontSee('payroll');
        $this->getJson(route('tags.suggestions'))->assertJsonMissing(['name' => 'payroll'])->assertJsonMissing(['name' => 'salary-talks']);
    }

    public function test_another_user_cannot_reach_a_private_page_through_the_mcp_server(): void
    {
        Sanctum::actingAs($this->other);

        $this->callTool('get-page-tool', ['id' => $this->secret->id])->assertSee('No page with that id.')->assertDontSee('zebra');
        $this->callTool('list-pages-tool', [])->assertDontSee('Salary talks');
    }

    public function test_only_the_creator_can_change_whether_a_page_is_private(): void
    {
        $shared = $this->space->pages()->create(['title' => 'Shared']);
        $shared->forceFill(['created_by' => $this->owner->id])->save();

        $this->actingAs($this->other)->put(route('pages.update', $shared), ['title' => 'Shared', 'is_private' => '1'])->assertRedirect();
        $this->assertFalse($shared->fresh()->is_private);

        Sanctum::actingAs($this->other);
        $this->callTool('update-page-tool', ['id' => $shared->id, 'private' => true])->assertSee('Only the creator');
    }

    public function test_the_creator_can_make_a_private_page_shared_again(): void
    {
        $this->actingAs($this->owner)->put(route('pages.update', $this->secret), ['title' => 'Salary talks', 'is_private' => '0'])->assertRedirect();

        $this->actingAs($this->other)->get(route('pages.show', $this->secret))->assertOk();
    }

    public function test_a_shared_child_of_a_private_page_stays_listed_and_keeps_its_parent_when_saved(): void
    {
        $child = $this->space->pages()->create(['title' => 'Public child', 'parent_id' => $this->secret->id]);

        $this->actingAs($this->other);
        $this->get(route('spaces.show', $this->space))->assertSee('Public child');
        $this->put(route('pages.update', $child), ['title' => 'Public child', 'parent_id' => ''])->assertRedirect();

        $this->assertSame($this->secret->id, $child->fresh()->parent_id);
    }

    public function test_a_new_child_of_a_private_page_starts_private_through_the_mcp_server(): void
    {
        Sanctum::actingAs($this->owner);

        $this->callTool('create-page-tool', ['space' => 'ops', 'title' => 'Follow-up', 'parent_id' => $this->secret->id])->assertOk();

        $this->assertTrue(Page::firstWhere('title', 'Follow-up')->is_private);
    }

    public function test_a_space_with_someone_elses_private_page_cannot_be_deleted(): void
    {
        $this->actingAs($this->other)->delete(route('spaces.destroy', $this->space))->assertSessionHasErrors('space');

        $this->assertModelExists($this->space);
    }

    public function test_editing_a_card_keeps_its_link_to_a_page_the_editor_cannot_see(): void
    {
        $task = Task::createAtBottom(['title' => 'Follow up', 'page_id' => $this->secret->id]);

        $this->actingAs($this->other)->put(route('tasks.update', $task), ['title' => 'Follow up soon'])->assertRedirect();

        $this->assertSame($this->secret->id, $task->fresh()->page_id);
    }

    /** @param  array<string, mixed>  $arguments */
    private function callTool(string $name, array $arguments): TestResponse
    {
        return $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]);
    }
}
