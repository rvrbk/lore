<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CreatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_space_and_a_page_remember_the_signed_in_user_and_show_them(): void
    {
        $maker = User::factory()->create(['username' => 'rik']);
        $this->actingAs($maker);

        $this->post(route('spaces.store'), ['name' => 'Ops'])->assertRedirect();
        $space = Space::firstWhere('slug', 'ops');
        $this->post(route('pages.store', $space), ['title' => 'Runbook', 'body' => 'Step one'])->assertRedirect();
        $page = Page::firstWhere('title', 'Runbook');

        $this->assertSame($maker->id, $space->created_by);
        $this->assertSame($maker->id, $page->created_by);

        $this->get(route('spaces.show', $space))->assertOk()->assertSee('Created by rik on '.$space->created_at->format('j M Y'));
        $this->get(route('pages.show', $page))->assertOk()->assertSee('Created by rik on '.$page->created_at->format('j M Y'));
    }

    public function test_the_creator_is_shown_even_when_someone_else_is_signed_in(): void
    {
        $workspace = Workspace::factory()->create();
        $maker = User::factory()->inWorkspace($workspace)->create(['username' => 'rik']);
        $space = Space::forceCreate(['name' => 'Ops', 'workspace_id' => $workspace->id, 'created_by' => $maker->id]);
        $page = $space->pages()->create(['title' => 'Runbook']);
        $page->forceFill(['created_by' => $maker->id])->save();

        $this->actingAs(User::factory()->inWorkspace($workspace)->create(['username' => 'sam']));

        $this->get(route('pages.show', $page))->assertSee('Created by rik')->assertDontSee('Created by sam');
    }

    public function test_a_page_created_through_the_mcp_server_belongs_to_the_token_user(): void
    {
        $maker = User::factory()->create(['username' => 'rik']);
        Space::forceCreate(['name' => 'Ops', 'workspace_id' => $maker->workspace_id]);
        Sanctum::actingAs($maker);

        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create-page-tool', 'arguments' => ['space' => 'ops', 'title' => 'From an assistant']]])->assertOk();

        $this->assertSame($maker->id, Page::firstWhere('title', 'From an assistant')->created_by);
    }

    public function test_things_made_without_a_user_show_no_creator_and_do_not_break(): void
    {
        $workspace = Workspace::factory()->create();
        $space = Space::forceCreate(['name' => 'System', 'workspace_id' => $workspace->id]);
        $page = $space->pages()->create(['title' => 'Auto']);
        $this->assertNull($page->created_by);

        $this->actingAs(User::factory()->inWorkspace($workspace)->create());

        $this->get(route('spaces.show', $space))->assertOk()->assertDontSee('Created by');
        $this->get(route('pages.show', $page))->assertOk()->assertDontSee('Created by');
    }

    public function test_a_card_shows_who_created_it_and_when(): void
    {
        $this->travelTo('2026-03-05 10:00');
        $workspace = Workspace::factory()->create();
        $this->actingAs(User::factory()->inWorkspace($workspace)->create(['username' => 'rik']));
        $this->post(route('tasks.store'), ['title' => 'Renew domain'])->assertRedirect();

        $this->actingAs(User::factory()->inWorkspace($workspace)->create(['username' => 'sam']));

        $this->get(route('tasks.index'))->assertSee('rik · 5 Mar')->assertDontSee('sam · 5 Mar');
    }

    public function test_the_next_occurrence_of_a_repeating_card_keeps_its_creator(): void
    {
        $maker = User::factory()->create();
        $this->actingAs($maker);
        $task = Task::createAtBottom(['title' => 'Backups', 'recurrence' => 'weekly']);

        $this->actingAs(User::factory()->create());
        $task->moveTo('done', 0);

        $this->assertSame($maker->id, Task::firstWhere('status', 'todo')->created_by);
    }

    public function test_removing_the_creator_keeps_the_page(): void
    {
        $maker = User::factory()->create();
        $this->actingAs($maker);
        $page = Space::create(['name' => 'Ops'])->pages()->create(['title' => 'Runbook']);

        $maker->delete();

        $this->assertNull($page->fresh()->created_by);
    }
}
