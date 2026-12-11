<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceRegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function account(string $username): array
    {
        return ['username' => $username, 'email' => "{$username}@example.com", 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'];
    }

    public function test_the_first_account_gets_the_operators_workspace_with_every_module(): void
    {
        $this->post(route('register'), $this->account('rik'))->assertRedirect(route('dashboard'));

        $workspace = User::firstWhere('username', 'rik')->workspace;
        $this->assertTrue($workspace->is_operator);
        $this->assertEqualsCanonicalizing(Modules::keys(), $workspace->modules);
    }

    public function test_every_later_account_gets_a_workspace_of_its_own_with_only_the_core(): void
    {
        $this->post(route('register'), $this->account('rik'));
        $this->post(route('logout'));

        $this->post(route('register'), $this->account('eve'))->assertRedirect(route('login'));

        $eve = User::firstWhere('username', 'eve');
        $this->assertNotSame(User::firstWhere('username', 'rik')->workspace_id, $eve->workspace_id);
        $this->assertFalse($eve->workspace->is_operator);
        $this->assertSame(Modules::defaults(), $eve->workspace->modules);
        $this->assertSame(2, Workspace::count());
    }

    public function test_an_account_made_without_a_workspace_gets_one_with_only_the_core(): void
    {
        $user = User::create(['username' => 'sam', 'password' => 'secret-pass']);

        $this->assertSame(Modules::defaults(), $user->workspace->modules);
        $this->assertFalse($user->workspace->is_operator);
    }

    public function test_a_new_account_can_start_a_workspace_with_its_own_name(): void
    {
        $this->operator();

        $this->post(route('register'), $this->account('eve') + ['workspace_choice' => 'create', 'workspace_name' => 'Eve Design'])->assertRedirect(route('login'));

        $workspace = User::firstWhere('username', 'eve')->workspace;
        $this->assertSame('Eve Design', $workspace->name);
        $this->assertNotNull($workspace->join_code);
    }

    public function test_a_new_account_can_join_a_workspace_with_its_code_and_waits_for_approval(): void
    {
        $this->operator();
        $workspace = Workspace::factory()->customer()->create(['name' => 'Acme Studio']);

        $this->post(route('register'), $this->account('sam') + ['workspace_choice' => 'join', 'workspace_code' => strtoupper($workspace->join_code)])->assertRedirect(route('login'));

        $sam = User::firstWhere('username', 'sam');
        $this->assertSame($workspace->id, $sam->workspace_id);
        $this->assertFalse($sam->isApproved());
        $this->assertSame(1, Workspace::where('is_operator', false)->count());
    }

    public function test_a_wrong_closed_or_operator_code_is_refused_and_creates_nothing(): void
    {
        $operator = $this->operator();
        $closed = Workspace::factory()->customer()->create();
        $closedCode = $closed->join_code;
        $closed->update(['join_code' => null]);

        foreach (['nonsense', '', $operator->join_code ?? 'operator', $closedCode] as $code) {
            $this->post(route('register'), $this->account('sam') + ['workspace_choice' => 'join', 'workspace_code' => $code])->assertSessionHasErrors('workspace_code');
        }

        $this->assertNull(User::firstWhere('username', 'sam'));
        $this->assertSame(1, User::count());
    }

    public function test_the_registration_form_offers_the_choice_and_prefills_a_code_from_the_link(): void
    {
        $this->operator();

        $this->get(route('register', ['code' => 'abc123']))->assertOk()->assertSee('Start a new workspace')->assertSee('value="abc123"', false);
    }

    public function test_the_very_first_registration_does_not_ask_for_a_workspace(): void
    {
        $this->get(route('register'))->assertOk()->assertDontSee('Start a new workspace');
    }

    private function operator(): Workspace
    {
        $this->post(route('register'), $this->account('rik'));
        $this->post(route('logout'));

        return User::firstWhere('username', 'rik')->workspace;
    }
}
