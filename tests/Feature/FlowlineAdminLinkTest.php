<?php

namespace Tests\Feature;

use App\Models\ProvisioningInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlowlineAdminLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.flowline' => ['url' => 'https://flowline.test', 'token' => 'secret']]);
    }

    public function test_the_page_lets_the_admin_choose_among_flowlines_organizations(): void
    {
        Http::fake(['flowline.test/api/provisioning/organizations' => Http::response(['organizations' => [
            ['id' => 4, 'name' => 'Hope NGO', 'users' => 2],
        ]])]);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('flowline.index'))->assertOk()
            ->assertSee('Hope NGO (2 users)')
            ->assertSee('New organization…');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret'));
    }

    public function test_it_prints_the_setup_link_for_the_chosen_organization(): void
    {
        Http::fake([
            'flowline.test/api/provisioning/admin-invitations' => Http::response([
                'organization' => ['id' => 4, 'name' => 'Hope NGO'], 'email' => 'grace@hope.test',
                'link' => 'https://flowline.test/invitations/abc', 'expires_at' => now()->addDays(7)->toIso8601String(),
            ], 201),
            'flowline.test/api/provisioning/organizations' => Http::response(['organizations' => [['id' => 4, 'name' => 'Hope NGO', 'users' => 0]]]),
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('flowline.store'), ['organization' => '4', 'email' => 'grace@hope.test'])
            ->assertOk()
            ->assertSee('https://flowline.test/invitations/abc')
            ->assertSee('Setup link for grace@hope.test')
            ->assertSee('Copy link');

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['organization_id'] === 4 && ! isset($request['organization_name']));
    }

    public function test_a_new_organization_needs_a_name_and_is_sent_by_name(): void
    {
        Http::fake([
            'flowline.test/api/provisioning/admin-invitations' => Http::response([
                'organization' => ['id' => 9, 'name' => 'Fresh Org'], 'email' => 'a@fresh.test',
                'link' => 'https://flowline.test/invitations/xyz', 'expires_at' => now()->addDays(7)->toIso8601String(),
            ], 201),
            'flowline.test/api/provisioning/organizations' => Http::response(['organizations' => [['id' => 9, 'name' => 'Fresh Org', 'users' => 0]]]),
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('flowline.store'), ['organization' => 'new', 'email' => 'a@fresh.test'])->assertSessionHasErrors('organization_name');

        $this->post(route('flowline.store'), ['organization' => 'new', 'organization_name' => 'Fresh Org', 'email' => 'a@fresh.test'])
            ->assertOk()
            ->assertSee('https://flowline.test/invitations/xyz');

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['organization_name'] === 'Fresh Org' && ! isset($request['organization_id']));
    }

    public function test_flowlines_refusal_is_shown_back(): void
    {
        Http::fake(['flowline.test/*' => Http::response(['message' => 'That email address already has an account.'], 422)]);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('flowline.store'), ['organization' => '4', 'email' => 'taken@hope.test'])
            ->assertSessionHasErrors(['flowline' => 'That email address already has an account.']);
    }

    public function test_only_admins_can_use_it(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('flowline.index'))->assertForbidden();
        $this->post(route('flowline.store'), ['organization' => 'new', 'organization_name' => 'X', 'email' => 'a@b.test'])->assertForbidden();
    }

    public function test_the_menu_shows_flowline_to_an_operator_admin_with_the_module_on(): void
    {
        $user = User::factory()->admin()->create();
        $user->workspace->update(['modules' => [...($user->workspace->modules ?? []), 'flowline']]);
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertOk()->assertSee('href="'.route('flowline.index').'"', false);
    }

    public function test_it_prints_a_sign_up_link_for_a_new_vsla_group(): void
    {
        config(['services.vsla' => ['url' => 'https://vsla.test', 'token' => 'vsla-secret']]);
        Http::fake([
            'vsla.test/api/provisioning/group-invitations' => Http::response([
                'email' => 'grace@kasese.test', 'group_name' => 'Kasese Women',
                'link' => 'https://vsla.test/start/abc', 'expires_at' => now()->addDays(7)->toIso8601String(),
            ], 201),
            'flowline.test/api/provisioning/organizations' => Http::response(['organizations' => []]),
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('flowline.vsla.store'), ['vsla_email' => 'grace@kasese.test', 'vsla_group_name' => 'Kasese Women'])
            ->assertOk()
            ->assertSee('https://vsla.test/start/abc')
            ->assertSee('Sign-up link for grace@kasese.test')
            ->assertSee("getElementById('vsla').scrollIntoView()", false);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer vsla-secret') && $request['email'] === 'grace@kasese.test' && $request['group_name'] === 'Kasese Women');
    }

    public function test_a_vsla_refusal_is_shown_and_only_admins_can_ask(): void
    {
        config(['services.vsla' => ['url' => 'https://vsla.test', 'token' => 'vsla-secret']]);
        Http::fake(['vsla.test/*' => Http::response(['message' => 'That email address already has an officer account.'], 422)]);

        $this->actingAs(User::factory()->create());
        $this->post(route('flowline.vsla.store'), ['vsla_email' => 'grace@kasese.test'])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->from(route('flowline.index'))->post(route('flowline.vsla.store'), ['vsla_email' => 'grace@kasese.test'])
            ->assertRedirect(route('flowline.index'))->assertSessionHasErrors(['vsla' => 'That email address already has an officer account.']);
    }

    public function test_each_link_made_is_logged_without_the_link_itself(): void
    {
        config(['services.vsla' => ['url' => 'https://vsla.test', 'token' => 'vsla-secret']]);
        Http::fake([
            'flowline.test/api/provisioning/admin-invitations' => Http::response([
                'organization' => ['id' => 4, 'name' => 'Hope NGO'], 'email' => 'grace@hope.test',
                'link' => 'https://flowline.test/invitations/abc', 'expires_at' => now()->addDays(7)->toIso8601String(),
            ], 201),
            'vsla.test/api/provisioning/group-invitations' => Http::response([
                'email' => 'sam@kasese.test', 'group_name' => 'Kasese Women',
                'link' => 'https://vsla.test/start/abc', 'expires_at' => now()->addDays(7)->toIso8601String(),
            ], 201),
            'flowline.test/api/provisioning/organizations' => Http::response(['organizations' => []]),
        ]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->post(route('flowline.store'), ['organization' => '4', 'email' => 'grace@hope.test'])->assertOk();
        $this->post(route('flowline.vsla.store'), ['vsla_email' => 'sam@kasese.test', 'vsla_group_name' => 'Kasese Women'])->assertOk();

        $this->assertDatabaseHas('provisioning_invitations', ['user_id' => $admin->id, 'kind' => 'flowline_admin', 'email' => 'grace@hope.test', 'target_name' => 'Hope NGO']);
        $this->assertDatabaseHas('provisioning_invitations', ['user_id' => $admin->id, 'kind' => 'vsla_group', 'email' => 'sam@kasese.test', 'target_name' => 'Kasese Women']);

        $this->get(route('flowline.index'))->assertOk()
            ->assertSee('Flowline admin')->assertSee('VSLA officer')
            ->assertSee('grace@hope.test')->assertSee('Kasese Women')
            ->assertDontSee('flowline.test/invitations/abc')->assertDontSee('vsla.test/start/abc');
    }

    public function test_a_refused_request_is_not_logged_and_the_log_marks_lapsed_links(): void
    {
        Http::fake([
            'flowline.test/api/provisioning/admin-invitations' => Http::response(['message' => 'No.'], 422),
            'flowline.test/api/provisioning/organizations' => Http::response(['organizations' => []]),
        ]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->post(route('flowline.store'), ['organization' => '4', 'email' => 'taken@hope.test']);
        $this->assertDatabaseCount('provisioning_invitations', 0);

        ProvisioningInvitation::factory()->create(['user_id' => $admin->id, 'expires_at' => now()->subDay()]);
        $this->get(route('flowline.index'))->assertSee('Lapsed');
    }
}
