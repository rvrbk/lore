<?php

namespace Tests\Feature;

use App\Models\Space;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkspaceAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Workspace $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->customer = Workspace::factory()->customer()->create(['name' => 'Acme Studio']);
    }

    /** @return array<string, array{string, string}> */
    public static function adminRoutes(): array
    {
        return [
            'the list' => ['get', 'admin.workspaces.index'],
            'a workspace' => ['get', 'admin.workspaces.show'],
            'creating one' => ['post', 'admin.workspaces.store'],
            'saving one' => ['put', 'admin.workspaces.update'],
            'a new code' => ['post', 'admin.workspaces.code'],
            'closing joining' => ['delete', 'admin.workspaces.code.close'],
            'deleting one' => ['delete', 'admin.workspaces.destroy'],
            'moving a member' => ['put', 'admin.users.workspace'],
        ];
    }

    private function addressOf(string $route): string
    {
        return $route === 'admin.users.workspace' ? route($route, $this->admin) : (str_ends_with($route, 'index') || str_ends_with($route, 'store') ? route($route) : route($route, $this->customer));
    }

    #[DataProvider('adminRoutes')]
    public function test_a_member_of_a_customer_workspace_cannot_use_the_admin_screen(string $method, string $route): void
    {
        $this->actingAs(User::factory()->inWorkspace($this->customer)->create());

        $this->call($method, $this->addressOf($route))->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_an_ordinary_member_of_the_operator_workspace_cannot_use_the_admin_screen(string $method, string $route): void
    {
        $this->actingAs(User::factory()->inWorkspace($this->admin->workspace)->create());

        $this->call($method, $this->addressOf($route))->assertForbidden();
    }

    public function test_an_admin_role_outside_the_operator_workspace_opens_nothing(): void
    {
        $stray = User::factory()->admin()->inWorkspace($this->customer)->create();
        $this->actingAs($stray);

        $this->assertFalse($stray->isAdmin());
        $this->get(route('admin.workspaces.index'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_the_roles_screen_refuses_the_admin_role_for_an_account_outside_the_operator_workspace(): void
    {
        $member = User::factory()->inWorkspace($this->customer)->create();

        $this->actingAs($this->admin)->put(route('admin.users.role', $member), ['roles' => ['admin']])->assertStatus(422);

        $this->assertFalse($member->fresh()->hasRole(User::ROLE_ADMIN));
    }

    public function test_the_list_shows_every_workspace_with_its_members_and_modules(): void
    {
        User::factory()->inWorkspace($this->customer)->count(2)->create();

        $this->actingAs($this->admin)->get(route('admin.workspaces.index'))->assertOk()
            ->assertSee('Acme Studio')->assertSee('2 members')->assertSee('operator');
    }

    public function test_a_workspace_is_created_with_the_core_and_the_chosen_optional_modules_and_a_join_code(): void
    {
        $this->actingAs($this->admin)->post(route('admin.workspaces.store'), ['name' => 'Globex', 'modules' => ['clients', 'hours']])->assertRedirect();

        $globex = Workspace::firstWhere('name', 'Globex');
        $this->assertEqualsCanonicalizing(['core', 'clients', 'hours'], $globex->modules);
        $this->assertFalse($globex->is_operator);
        $this->assertNotNull($globex->join_code);
    }

    public function test_an_internal_module_cannot_be_chosen_for_a_new_workspace(): void
    {
        $this->actingAs($this->admin)->post(route('admin.workspaces.store'), ['name' => 'Globex', 'modules' => ['prospects']])->assertSessionHasErrors('modules.0');

        $this->assertNull(Workspace::firstWhere('name', 'Globex'));
    }

    public function test_a_workspace_is_renamed_and_its_modules_switched(): void
    {
        $this->customer->setOptionalModules(['clients']);

        $this->actingAs($this->admin)->put(route('admin.workspaces.update', $this->customer), ['name' => 'Acme Group', 'modules' => ['hours']])->assertRedirect();

        $this->customer->refresh();
        $this->assertSame('Acme Group', $this->customer->name);
        $this->assertTrue($this->customer->hasModule('hours'));
        $this->assertFalse($this->customer->hasModule('clients'));
        $this->assertTrue($this->customer->hasModule('core'));
    }

    public function test_unchecking_every_module_leaves_the_core(): void
    {
        $this->customer->setOptionalModules(['clients']);

        $this->actingAs($this->admin)->put(route('admin.workspaces.update', $this->customer), ['name' => 'Acme Studio'])->assertRedirect();

        $this->assertSame(['core'], $this->customer->fresh()->modules);
    }

    public function test_internal_modules_can_only_be_switched_in_the_operator_workspace(): void
    {
        $this->actingAs($this->admin)->put(route('admin.workspaces.update', $this->customer), ['name' => 'Acme Studio', 'modules' => ['vault']])->assertSessionHasErrors('modules.0');

        $this->actingAs($this->admin)->put(route('admin.workspaces.update', $this->admin->workspace), ['name' => 'Lore', 'modules' => array_diff(Modules::keys(), ['core', 'vault'])])->assertRedirect();

        $this->assertFalse($this->admin->workspace->fresh()->hasModule('vault'));
        $this->assertTrue($this->admin->workspace->fresh()->hasModule('deploy'));
    }

    public function test_the_workspace_page_shows_its_join_code_and_members(): void
    {
        User::factory()->inWorkspace($this->customer)->create(['username' => 'ada']);

        $this->actingAs($this->admin)->get(route('admin.workspaces.show', $this->customer))->assertOk()
            ->assertSee($this->customer->join_code)->assertSee('ada');
    }

    public function test_a_new_code_replaces_the_old_one_and_joining_can_be_closed(): void
    {
        $old = $this->customer->join_code;
        $this->actingAs($this->admin);

        $this->post(route('admin.workspaces.code', $this->customer))->assertRedirect();
        $this->assertNotSame($old, $this->customer->fresh()->join_code);
        $this->assertNull(Workspace::joinableWith($old));

        $this->delete(route('admin.workspaces.code.close', $this->customer))->assertRedirect();
        $this->assertNull($this->customer->fresh()->join_code);
    }

    public function test_the_operator_workspace_has_no_code_and_cannot_be_deleted(): void
    {
        $operator = $this->admin->workspace;
        $this->actingAs($this->admin);

        $this->assertNull($operator->join_code);
        $this->post(route('admin.workspaces.code', $operator))->assertStatus(422);
        $this->delete(route('admin.workspaces.destroy', $operator))->assertStatus(422);
        $this->assertNotNull($operator->fresh());
    }

    public function test_an_empty_workspace_can_be_deleted_but_one_with_members_cannot(): void
    {
        $member = User::factory()->inWorkspace($this->customer)->create();
        $this->actingAs($this->admin);

        $this->delete(route('admin.workspaces.destroy', $this->customer))->assertStatus(422);
        $this->assertNotNull($this->customer->fresh());

        $member->delete();
        $this->delete(route('admin.workspaces.destroy', $this->customer))->assertRedirect(route('admin.workspaces.index'));
        $this->assertNull($this->customer->fresh());
    }

    public function test_a_workspace_with_content_is_not_deleted(): void
    {
        Space::forceCreate(['name' => 'Notes', 'workspace_id' => $this->customer->id]);

        $this->actingAs($this->admin)->delete(route('admin.workspaces.destroy', $this->customer))->assertSessionHasErrors('delete');

        $this->assertNotNull($this->customer->fresh());
    }

    public function test_a_member_is_moved_to_another_workspace(): void
    {
        $member = User::factory()->inWorkspace($this->customer)->create();
        $other = Workspace::factory()->customer()->create();

        $this->actingAs($this->admin)->put(route('admin.users.workspace', $member), ['workspace_id' => $other->id])->assertRedirect();

        $this->assertSame($other->id, $member->fresh()->workspace_id);
    }

    public function test_an_admin_cannot_move_themselves_or_another_admin_or_to_a_missing_workspace(): void
    {
        $otherAdmin = User::factory()->admin()->create();
        $member = User::factory()->inWorkspace($this->customer)->create();
        $this->actingAs($this->admin);

        $this->put(route('admin.users.workspace', $this->admin), ['workspace_id' => $this->customer->id])->assertStatus(422);
        $this->put(route('admin.users.workspace', $otherAdmin), ['workspace_id' => $this->customer->id])->assertStatus(422);
        $this->put(route('admin.users.workspace', $member), ['workspace_id' => 9999])->assertSessionHasErrors('workspace_id');

        $this->assertSame($this->admin->workspace_id, $this->admin->fresh()->workspace_id);
        $this->assertSame($this->customer->id, $member->fresh()->workspace_id);
    }

    public function test_the_users_screen_shows_each_accounts_workspace(): void
    {
        User::factory()->pending()->inWorkspace($this->customer)->create(['username' => 'newbie']);

        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->assertSee('workspace Acme Studio');
    }

    public function test_the_settings_menu_offers_workspaces_to_admins_only(): void
    {
        $this->actingAs($this->admin)->get(route('settings.index'))->assertSee('Workspaces');

        $this->actingAs(User::factory()->inWorkspace($this->customer)->create())->get(route('settings.index'))->assertOk()->assertDontSee('Workspaces');
    }
}
