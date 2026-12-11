<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PendingUserApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $name): void
    {
        $this->post(route('register'), ['username' => $name, 'email' => "$name@example.com", 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass']);
    }

    public function test_the_first_account_is_approved_and_signed_in_straight_away(): void
    {
        $this->register('rik');

        $this->assertAuthenticated();
        $this->assertTrue(User::firstOrFail()->isApproved());
    }

    public function test_a_joining_account_is_approved_and_admins_get_a_telegram_message(): void
    {
        config(['services.telegram' => ['token' => 'bot-token']]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        User::factory()->create(['role' => User::ROLE_ADMIN, 'telegram_chat_id' => '111']);
        User::factory()->create(['telegram_chat_id' => '222']);
        $invitation = Invitation::factory()->create();

        $this->post(route('register'), ['username' => 'eve', 'email' => 'eve@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'invite' => $invitation->token]);

        $this->assertAuthenticated();
        $this->assertTrue(User::where('username', 'eve')->firstOrFail()->isApproved());
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['chat_id'] === '111' && str_contains($request['text'], 'eve') && str_contains($request['text'], 'by invitation'));
    }

    public function test_an_account_still_waiting_for_approval_cannot_log_in(): void
    {
        User::factory()->pending()->create(['username' => 'eve', 'password' => 'secret-pass']);

        $this->post(route('login'), ['username' => 'eve', 'password' => 'secret-pass'])->assertSessionHasErrors(['username' => 'Your account is waiting for approval.']);
        $this->assertGuest();
    }

    public function test_an_admin_can_approve_and_the_user_can_then_log_in(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $eve = User::factory()->pending()->create(['username' => 'eve', 'password' => 'secret-pass']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('eve');
        $this->post(route('admin.users.approve', $eve))->assertRedirect();
        $this->post(route('logout'));

        $this->assertTrue($eve->fresh()->isApproved());
        $this->post(route('login'), ['username' => 'eve', 'password' => 'secret-pass'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($eve);
    }

    public function test_an_admin_can_reject_a_pending_account_but_not_remove_an_approved_one(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $eve = User::factory()->pending()->create();
        $sam = User::factory()->create();

        $this->actingAs($admin);
        $this->delete(route('admin.users.reject', $eve))->assertRedirect();
        $this->delete(route('admin.users.reject', $sam))->assertStatus(422);

        $this->assertModelMissing($eve);
        $this->assertModelExists($sam);
    }

    public function test_regular_users_cannot_see_or_use_the_approvals(): void
    {
        $eve = User::factory()->pending()->create();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->post(route('admin.users.approve', $eve))->assertForbidden();
        $this->delete(route('admin.users.reject', $eve))->assertForbidden();
        $this->assertFalse($eve->fresh()->isApproved());
    }

    public function test_an_admin_can_give_another_account_several_roles(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $member = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.role', $member), ['roles' => [User::ROLE_DEVELOPER, User::ROLE_MEMBER]])->assertRedirect();
        $this->assertSame([User::ROLE_DEVELOPER, User::ROLE_MEMBER], $member->fresh()->roles());
        $this->assertFalse($member->fresh()->isAdmin());

        $this->put(route('admin.users.role', $member), ['roles' => [User::ROLE_ADMIN, User::ROLE_DEVELOPER]]);
        $this->assertTrue($member->fresh()->isAdmin());
        $this->assertSame(User::ROLE_ADMIN, $member->fresh()->role);

        $this->put(route('admin.users.role', $member), ['roles' => ['wizard']])->assertSessionHasErrors('roles.0');
        $this->put(route('admin.users.role', $member), ['roles' => []])->assertSessionHasErrors('roles');

        $this->put(route('admin.users.role', $admin), ['roles' => [User::ROLE_DEVELOPER, User::ROLE_MEMBER]])->assertRedirect();
        $this->assertSame([User::ROLE_ADMIN, User::ROLE_DEVELOPER, User::ROLE_MEMBER], $admin->fresh()->roles());
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_only_admins_can_change_roles(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->put(route('admin.users.role', $other), ['roles' => [User::ROLE_ADMIN]])->assertForbidden();
        $this->assertFalse($other->fresh()->isAdmin());
    }

    public function test_the_set_role_command_changes_the_roles(): void
    {
        $user = User::factory()->create(['username' => 'dev']);

        $this->artisan('lore:set-role dev developer,member')->assertSuccessful();
        $this->assertSame([User::ROLE_DEVELOPER, User::ROLE_MEMBER], $user->fresh()->roles());

        $this->artisan('lore:set-role dev wizard')->assertFailed();
    }

    public function test_an_admin_can_delete_an_approved_account_with_its_data(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $member = User::factory()->create();
        $member->reminders()->create(['title' => 'x', 'due_at' => now()]);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $member))->assertRedirect()->assertSessionHas('status');

        $this->assertModelMissing($member);
        $this->assertDatabaseMissing('reminders', ['user_id' => $member->id]);
    }

    public function test_deleting_refuses_yourself_other_admins_and_non_admins_asking(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $otherAdmin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $member = User::factory()->create();

        $this->actingAs($admin)->delete(route('admin.users.destroy', $admin))->assertStatus(422);
        $this->delete(route('admin.users.destroy', $otherAdmin))->assertStatus(422);
        $this->actingAs($member)->delete(route('admin.users.destroy', $otherAdmin))->assertForbidden();

        $this->assertModelExists($admin);
        $this->assertModelExists($otherAdmin);
    }
}
