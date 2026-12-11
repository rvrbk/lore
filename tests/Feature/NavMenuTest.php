<?php

namespace Tests\Feature;

use App\Models\NavVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_visiting_a_menu_item_counts_but_polling_and_other_pages_do_not(): void
    {
        $this->get(route('tags.index'))->assertOk();
        $this->get(route('tags.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
        $this->getJson(route('deploy.state'));

        $this->assertSame(['tags' => 2], NavVisit::where('user_id', $this->user->id)->pluck('visits', 'item')->all());
    }

    public function test_most_used_item_is_listed_first_after_home(): void
    {
        NavVisit::create(['user_id' => $this->user->id, 'item' => 'incidents', 'visits' => 5]);
        NavVisit::create(['user_id' => $this->user->id, 'item' => 'tags', 'visits' => 3]);

        $this->get(route('dashboard'))->assertSeeInOrder(['>Home</a>', 'Incidents', 'Tags', 'Kanban'], false);
    }

    public function test_menu_order_and_counts_are_per_user(): void
    {
        $other = User::factory()->create();
        NavVisit::create(['user_id' => $other->id, 'item' => 'incidents', 'visits' => 9]);

        $this->get(route('tags.index'))->assertOk();
        $this->get(route('dashboard'))->assertSeeInOrder(['>Home</a>', 'Tags', 'Incidents'], false);

        $this->assertSame(['tags' => 1], NavVisit::where('user_id', $this->user->id)->pluck('visits', 'item')->all());
        $this->assertSame(['incidents' => 9], NavVisit::where('user_id', $other->id)->pluck('visits', 'item')->all());
    }

    public function test_the_finance_items_share_a_submenu_for_admins_that_is_open_on_their_pages(): void
    {
        $this->get(route('dashboard'))->assertDontSee('>Finance<span', false);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->get(route('dashboard'))->assertSeeInOrder(['<details >', 'Finance', 'Bookkeeping', 'Hours', '</details>'], false);
        $this->get(route('bookkeeping.index'))->assertSeeInOrder(['<details  open >', 'Finance'], false);
    }

    public function test_clients_and_prospects_share_a_submenu_that_is_open_on_their_pages(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->get(route('dashboard'))->assertSeeInOrder(['<details >', 'Clients &amp; prospects', 'Clients', 'Prospects', '</details>'], false);
        $this->get(route('prospects.index'))->assertSeeInOrder(['<details  open >', 'Clients &amp; prospects'], false);
    }

    public function test_each_role_sees_its_own_menu_items(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_DEVELOPER]));
        $this->get(route('tags.index'))
            ->assertSee('href="'.route('monitors.index').'"', false)
            ->assertSee('href="'.route('deploy.index').'"', false)
            ->assertDontSee('href="'.route('pointy.index').'"', false)
            ->assertDontSee('href="'.route('bookkeeping.index').'"', false);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_MEMBER]));
        $this->get(route('dashboard'))
            ->assertSee('href="'.route('tasks.index').'"', false)
            ->assertSee('href="'.route('pointy.index').'"', false)
            ->assertDontSee('href="'.route('analytics.index').'"', false)
            ->assertDontSee('href="'.route('vault.index').'"', false);
    }

    public function test_the_command_palette_follows_the_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_MEMBER]));

        $this->get(route('dashboard'))->assertDontSee('&quot;Server health&quot;', false)->assertSee('&quot;Reminders&quot;', false);
    }

    public function test_an_account_with_several_roles_switches_the_menu_between_them(): void
    {
        $user = User::factory()->create();
        $user->assignRoles([User::ROLE_ADMIN, User::ROLE_MEMBER]);
        $this->actingAs($user);

        $this->get(route('tags.index'))->assertSee('href="'.route('bookkeeping.index').'"', false)->assertSee('action="'.route('role.switch').'"', false);

        $this->post(route('role.switch'), ['role' => User::ROLE_MEMBER])->assertRedirect(route('dashboard'));
        $this->get(route('tags.index'))
            ->assertDontSee('href="'.route('bookkeeping.index').'"', false)
            ->assertSee('href="'.route('pointy.index').'"', false);

        $this->assertTrue($user->fresh()->isAdmin());
        $this->get(route('bookkeeping.index'))->assertOk();
    }

    public function test_the_switcher_is_hidden_with_one_role_and_refuses_roles_not_held(): void
    {
        $this->get(route('tags.index'))->assertDontSee('action="'.route('role.switch').'"', false);

        $this->post(route('role.switch'), ['role' => User::ROLE_ADMIN])->assertStatus(422);
        $this->assertFalse($this->user->fresh()->isAdmin());
    }
}
