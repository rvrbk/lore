<?php

namespace Tests\Feature;

use App\Models\Invitation;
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

    public function test_an_account_made_without_a_workspace_gets_one_with_only_the_core(): void
    {
        $user = User::create(['username' => 'sam', 'password' => 'secret-pass']);

        $this->assertSame(Modules::defaults(), $user->workspace->modules);
        $this->assertFalse($user->workspace->is_operator);
    }

    public function test_registration_is_closed_without_an_invitation(): void
    {
        $this->operator();

        $this->get(route('register'))->assertOk()->assertSee('By invitation only')->assertDontSee('name="password"', false);
        $this->post(route('register'), $this->account('eve'))->assertSessionHasErrors('invite');

        $this->assertNull(User::firstWhere('username', 'eve'));
        $this->assertGuest();
    }

    public function test_an_invitation_lets_a_new_account_straight_into_its_workspace(): void
    {
        $this->operator();
        $workspace = Workspace::factory()->customer()->create(['name' => 'Acme Studio']);
        $invitation = Invitation::factory()->create(['workspace_id' => $workspace->id]);

        $this->get(route('register', ['invite' => $invitation->token]))->assertOk()->assertSee('Acme Studio')->assertSee($invitation->token);
        $this->post(route('register'), $this->account('sam') + ['invite' => $invitation->token])->assertRedirect(route('dashboard'));

        $sam = User::firstWhere('username', 'sam');
        $this->assertSame($workspace->id, $sam->workspace_id);
        $this->assertTrue($sam->isApproved());
        $this->assertAuthenticatedAs($sam);
        $this->assertSame($sam->id, $invitation->fresh()->accepted_by);
        $this->assertSame(2, Workspace::count());
    }

    public function test_an_invitation_works_only_once(): void
    {
        $this->operator();
        $invitation = Invitation::factory()->create();

        $this->post(route('register'), $this->account('sam') + ['invite' => $invitation->token]);
        $this->post(route('logout'));
        $this->post(route('register'), $this->account('eve') + ['invite' => $invitation->token])->assertSessionHasErrors('invite');

        $this->assertNull(User::firstWhere('username', 'eve'));
        $this->get(route('register', ['invite' => $invitation->token]))->assertSee('By invitation only');
    }

    public function test_an_expired_or_unknown_invitation_is_refused(): void
    {
        $this->operator();
        $expired = Invitation::factory()->expired()->create();

        foreach ([$expired->token, 'nonsense', ''] as $token) {
            $this->post(route('register'), $this->account('sam') + ['invite' => $token])->assertSessionHasErrors('invite');
        }

        $this->assertNull(User::firstWhere('username', 'sam'));
    }

    public function test_an_invitation_for_an_email_address_only_works_with_that_address(): void
    {
        $this->operator();
        $invitation = Invitation::factory()->create(['email' => 'sam@example.com']);

        $this->get(route('register', ['invite' => $invitation->token]))->assertSee('value="sam@example.com"', false);
        $this->post(route('register'), ['email' => 'other@example.com'] + $this->account('sam') + ['invite' => $invitation->token])->assertSessionHasErrors('email');
        $this->assertNull(User::firstWhere('username', 'sam'));
        $this->assertNull($invitation->fresh()->accepted_at);

        $this->post(route('register'), ['email' => 'SAM@example.com'] + $this->account('sam') + ['invite' => $invitation->token])->assertRedirect(route('dashboard'));
    }

    public function test_the_very_first_registration_needs_no_invitation(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('name="password"', false)->assertDontSee('By invitation only');
    }

    private function operator(): Workspace
    {
        $this->post(route('register'), $this->account('rik'));
        $this->post(route('logout'));

        return User::firstWhere('username', 'rik')->workspace;
    }
}
