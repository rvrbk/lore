<?php

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Modules;
use App\Support\NavMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string ...$modules): User
    {
        return User::factory()->inWorkspace(Workspace::factory()->customer()->withModules($modules)->create())->create();
    }

    /** @return list<string> */
    private function toolNames(User $user): array
    {
        Sanctum::actingAs($user);
        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk();

        return collect($response->json('result.tools'))->pluck('name')->all();
    }

    public function test_every_mcp_tool_belongs_to_exactly_one_module(): void
    {
        $registered = collect(Modules::MODULES)->flatMap(fn (array $module) => $module['tools']);
        $onDisk = collect(glob(app_path('Mcp/Tools/*Tool.php')))->map(fn (string $file) => 'App\\Mcp\\Tools\\'.basename($file, '.php'));

        $this->assertSame([], $onDisk->diff($registered)->values()->all(), 'A tool is not in any module, so nobody could use it.');
        $this->assertSame([], $registered->duplicates()->values()->all(), 'A tool is in two modules.');
    }

    public function test_every_menu_item_belongs_to_exactly_one_module(): void
    {
        $items = array_keys(NavMenu::ITEMS);
        $registered = collect(Modules::MODULES)->flatMap(fn (array $module) => $module['nav']);

        $this->assertSame([], array_values(array_diff($items, $registered->all())));
        $this->assertSame([], $registered->duplicates()->values()->all());
    }

    public function test_a_customer_workspace_only_has_the_core_menu(): void
    {
        $this->actingAs($this->customer());

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Kanban')->assertSee('Reminders')->assertSee('Assets')
            ->assertDontSee('Server health')->assertDontSee('Prospects')->assertDontSee('Vault')->assertDontSee('Bookkeeping');
    }

    /** @return array<string, array{string}> */
    public static function internalAndSwitchedOffRoutes(): array
    {
        return [
            'server health' => ['monitors.index'],
            'incidents' => ['incidents.index'],
            'deploys' => ['deploy.index'],
            'analytics' => ['analytics.index'],
            'prospects' => ['prospects.index'],
            'social posts' => ['social.index'],
            'bookkeeping, not switched on' => ['bookkeeping.index'],
            'hours, not switched on' => ['hours.index'],
            'clients, not switched on' => ['clients.index'],
            'company, not switched on' => ['company.show'],
            'scheduling, not switched on' => ['pointy.index'],
        ];
    }

    #[DataProvider('internalAndSwitchedOffRoutes')]
    public function test_a_customer_workspace_cannot_open_the_pages_of_modules_it_does_not_have(string $route): void
    {
        $this->actingAs($this->customer())->get(route($route))->assertNotFound();
    }

    public function test_a_customer_workspace_can_open_the_core_pages(): void
    {
        $this->actingAs($this->customer());

        foreach (['tasks.index', 'reminders.index', 'library.index', 'tags.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_switching_an_optional_module_on_opens_its_pages_and_menu_item(): void
    {
        $user = $this->customer('clients');

        $this->actingAs($user)->get(route('clients.index'))->assertOk();
        $this->get(route('dashboard'))->assertSee('Clients');
        $this->get(route('hours.index'))->assertNotFound();
    }

    public function test_an_internal_module_cannot_be_had_outside_the_operators_workspace(): void
    {
        $workspace = Workspace::factory()->customer()->create(['modules' => ['core', 'prospects', 'bookkeeping']]);

        $this->assertFalse($workspace->hasModule('prospects'));
        $this->assertTrue($workspace->hasModule('bookkeeping'));
        $this->assertTrue($workspace->hasModule(Modules::CORE));
        $this->assertFalse($workspace->hasModule('nonsense'));
    }

    public function test_the_operators_workspace_keeps_every_module(): void
    {
        $workspace = Workspace::factory()->create();

        foreach (Modules::keys() as $module) {
            $this->assertTrue($workspace->hasModule($module), $module);
        }
    }

    public function test_the_dashboard_and_search_leave_out_the_operators_sites_for_a_customer(): void
    {
        Monitor::factory()->create(['name' => 'Zebra production']);

        $this->actingAs($this->customer());

        $this->get(route('dashboard'))->assertOk()->assertDontSee('Zebra production')->assertDontSee('Server health');
        $this->get(route('search', ['q' => 'zebra']))->assertOk()->assertDontSee('Zebra production');
    }

    public function test_the_operator_still_sees_its_sites_on_the_dashboard_and_in_search(): void
    {
        Monitor::factory()->create(['name' => 'Zebra production']);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()->assertSee('Zebra production')->assertSee('Server health');
        $this->get(route('search', ['q' => 'zebra']))->assertSee('Zebra production');
    }

    public function test_a_customers_assistant_only_gets_the_tools_of_its_modules(): void
    {
        $core = $this->toolNames($this->customer());

        $this->assertContains('create-page-tool', $core);
        $this->assertContains('create-task-tool', $core);
        $this->assertNotContains('log-hours-tool', $core);
        $this->assertNotContains('create-invoice-tool', $core);
        $this->assertNotContains('list-prospects-tool', $core);
        $this->assertNotContains('queue-social-post-tool', $core);

        $this->assertContains('list-clients-tool', $this->toolNames($this->customer('clients')));
    }

    public function test_a_tool_of_a_module_the_workspace_lacks_cannot_be_called(): void
    {
        Sanctum::actingAs($this->customer());

        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-clients-tool', 'arguments' => []]]);

        $this->assertNotNull($response->json('error'));
    }

    public function test_the_operators_assistant_keeps_all_its_tools_for_an_admin(): void
    {
        $names = $this->toolNames(User::factory()->admin()->create());

        $this->assertContains('log-hours-tool', $names);
        $this->assertContains('create-invoice-tool', $names);
        $this->assertContains('list-prospects-tool', $names);
        $this->assertContains('queue-social-post-tool', $names);
        $this->assertCount(count(Modules::toolsFor(Workspace::factory()->make())), $names);
    }

    public function test_the_instructions_only_describe_the_modules_the_workspace_has(): void
    {
        $customer = Modules::instructionsFor(Workspace::factory()->customer()->create());
        $operator = Modules::instructionsFor(Workspace::factory()->create());

        $this->assertStringContainsString('Kanban board', $customer);
        $this->assertStringNotContainsString('verbeek.ug', $customer);
        $this->assertStringNotContainsString('BTW', $customer);
        $this->assertStringContainsString('verbeek.ug', $operator);
        $this->assertStringContainsString('urencriterium', $operator);
    }

    public function test_the_operator_can_switch_optional_modules_with_the_command(): void
    {
        $workspace = Workspace::factory()->customer()->create();

        $this->artisan('lore:workspace-modules', ['workspace' => $workspace->id, '--enable' => ['hours', 'clients']])->assertSuccessful();
        $this->assertTrue($workspace->fresh()->hasModule('hours'));

        $this->artisan('lore:workspace-modules', ['workspace' => $workspace->id, '--disable' => ['hours']])->assertSuccessful();
        $this->assertFalse($workspace->fresh()->hasModule('hours'));
        $this->assertTrue($workspace->fresh()->hasModule('clients'));
    }

    public function test_the_command_refuses_internal_and_unknown_modules(): void
    {
        $workspace = Workspace::factory()->customer()->create();

        $this->artisan('lore:workspace-modules', ['workspace' => $workspace->id, '--enable' => ['prospects']])->assertFailed();
        $this->artisan('lore:workspace-modules', ['workspace' => $workspace->id, '--enable' => ['nonsense']])->assertFailed();
        $this->artisan('lore:workspace-modules', ['workspace' => 9999])->assertFailed();

        $this->assertSame(['core'], $workspace->fresh()->modules);
    }
}
