<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivateSpaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private Space $diary;

    private Page $entry;

    protected function setUp(): void
    {
        parent::setUp();

        $workspace = Workspace::factory()->create();
        $this->owner = User::factory()->inWorkspace($workspace)->create();
        $this->other = User::factory()->inWorkspace($workspace)->create();
        $this->actingAs($this->owner)->post(route('spaces.store'), ['name' => 'Diary', 'is_private' => '1']);
        $this->diary = Space::sole();
        $this->post(route('pages.store', $this->diary), ['title' => 'Moonlit entry', 'body' => 'zebra thoughts']);
        $this->entry = Page::sole();
    }

    public function test_the_creator_sees_their_private_space_and_its_pages(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('spaces.show', $this->diary))->assertOk()->assertSee('Moonlit entry');
        $this->get(route('pages.show', $this->entry))->assertOk()->assertSee('zebra thoughts');
    }

    public function test_another_user_cannot_see_a_private_space_or_anything_in_it(): void
    {
        $this->actingAs($this->other);

        $this->get(route('spaces.show', $this->diary))->assertNotFound();
        $this->get(route('pages.show', $this->entry))->assertNotFound();
        $this->get(route('pages.create', $this->diary))->assertNotFound();
        $this->delete(route('spaces.destroy', $this->diary))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('Diary')->assertDontSee('Moonlit entry');
        $this->get(route('search', ['q' => 'zebra']))->assertDontSee('Moonlit entry');
    }

    public function test_another_user_cannot_reach_a_private_space_through_the_mcp_server(): void
    {
        Sanctum::actingAs($this->other);

        $this->callTool('list-spaces-tool', [])->assertDontSee('Diary');
        $this->callTool('create-page-tool', ['space' => 'diary', 'title' => 'Intruder'])->assertSee('No space with that slug.');
    }

    public function test_a_space_name_taken_by_a_hidden_space_gets_its_own_address(): void
    {
        $this->actingAs($this->other)->post(route('spaces.store'), ['name' => 'Diary'])->assertRedirect(route('spaces.show', 'diary-2'));
    }

    public function test_a_space_with_pages_by_another_user_cannot_be_made_private(): void
    {
        $this->actingAs($this->owner)->post(route('spaces.store'), ['name' => 'Team']);
        $team = Space::firstWhere('slug', 'team');
        $this->actingAs($this->other)->post(route('pages.store', $team), ['title' => 'Notes']);

        $this->actingAs($this->owner)->put(route('spaces.update', $team), ['name' => 'Team', 'is_private' => '1'])->assertSessionHasErrors('is_private');

        $this->assertFalse($team->fresh()->is_private);
    }

    public function test_only_the_creator_can_change_whether_a_space_is_private(): void
    {
        $this->actingAs($this->owner)->post(route('spaces.store'), ['name' => 'Team']);
        $team = Space::firstWhere('slug', 'team');

        $this->actingAs($this->other)->put(route('spaces.update', $team), ['name' => 'Team', 'is_private' => '1'])->assertRedirect();

        $this->assertFalse($team->fresh()->is_private);
    }

    public function test_the_creator_can_create_a_private_space_and_share_it_through_the_mcp_server(): void
    {
        Sanctum::actingAs($this->owner);

        $this->callTool('create-space-tool', ['name' => 'Journal', 'private' => true])->assertOk();
        $journal = Space::firstWhere('slug', 'journal');
        $this->assertTrue($journal->is_private);
        $this->assertSame($this->owner->id, $journal->created_by);

        $this->callTool('update-space-tool', ['space' => 'journal', 'private' => false])->assertOk();
        $this->assertFalse($journal->fresh()->is_private);
    }

    public function test_the_mcp_server_refuses_privacy_changes_the_web_app_would_refuse(): void
    {
        $this->actingAs($this->owner)->post(route('spaces.store'), ['name' => 'Team']);
        $team = Space::firstWhere('slug', 'team');
        $this->actingAs($this->other)->post(route('pages.store', $team), ['title' => 'Notes']);

        Sanctum::actingAs($this->other);
        $this->callTool('update-space-tool', ['space' => 'team', 'private' => true])->assertSee('Only the creator');
        $this->callTool('update-space-tool', ['space' => 'diary', 'name' => 'Mine'])->assertSee('No space with that slug.');

        Sanctum::actingAs($this->owner);
        $this->callTool('update-space-tool', ['space' => 'team', 'private' => true])->assertSee('cannot be made private');
    }

    /** @param  array<string, mixed>  $arguments */
    private function callTool(string $name, array $arguments): TestResponse
    {
        return $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]);
    }
}
