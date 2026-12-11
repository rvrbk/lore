<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvitationAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_makes_an_invitation_and_sees_its_link(): void
    {
        $admin = User::factory()->admin()->create();
        $workspace = Workspace::factory()->customer()->create();

        $this->actingAs($admin)->post(route('admin.workspaces.invitations.store', $workspace), ['email' => 'Sam@Example.com'])->assertRedirect();

        $invitation = $workspace->invitations()->firstOrFail();
        $this->assertSame('sam@example.com', $invitation->email);
        $this->assertSame($admin->id, $invitation->invited_by);
        $this->assertTrue($invitation->expires_at->isFuture());
        $this->get(route('admin.workspaces.show', $workspace))->assertSee(route('register', ['invite' => $invitation->token]), false);
    }

    public function test_an_invalid_email_is_refused(): void
    {
        $workspace = Workspace::factory()->customer()->create();

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.workspaces.invitations.store', $workspace), ['email' => 'nope'])->assertSessionHasErrors('email');
        $this->assertSame(0, Invitation::count());
    }

    public function test_a_revoked_invitation_no_longer_works_and_a_used_one_cannot_be_revoked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $open = Invitation::factory()->create();
        $used = Invitation::factory()->accepted()->create();

        $this->delete(route('admin.invitations.destroy', $open))->assertRedirect();
        $this->assertNull(Invitation::openWithToken($open->token));
        $this->delete(route('admin.invitations.destroy', $used))->assertStatus(422);
        $this->assertNotNull($used->fresh());
    }

    public function test_only_admins_of_the_operator_workspace_can_make_or_revoke_invitations(): void
    {
        $customer = Workspace::factory()->customer()->create();
        $invitation = Invitation::factory()->create(['workspace_id' => $customer->id]);

        foreach ([User::factory()->inWorkspace($customer)->create(), User::factory()->create()] as $user) {
            $this->actingAs($user);
            $this->post(route('admin.workspaces.invitations.store', $customer))->assertForbidden();
            $this->delete(route('admin.invitations.destroy', $invitation))->assertForbidden();
        }

        $this->assertSame(1, Invitation::count());
    }

    public function test_deleting_a_workspace_removes_its_open_invitations(): void
    {
        $workspace = Workspace::factory()->customer()->create();
        Invitation::factory()->create(['workspace_id' => $workspace->id]);

        $this->actingAs(User::factory()->admin()->create())->delete(route('admin.workspaces.destroy', $workspace))->assertRedirect();

        $this->assertSame(0, Invitation::count());
    }
}
