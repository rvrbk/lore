<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_installation_sends_everyone_to_setup(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('register'));
        $this->get(route('login'))->assertRedirect(route('register'));
    }

    public function test_guests_see_the_product_page_and_members_see_their_dashboard(): void
    {
        $user = User::factory()->create();

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('The control center for your business.')
            ->assertSee(route('pointy.show', 'lore'), false)
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('og:image', false)
            ->assertSee('href="https://verbeek.ug" target="_blank"', false)
            ->assertSeeInOrder(['a <a href="https://verbeek.ug"', 'The control center for your business.'], false);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Book a conversation');
    }

    public function test_the_other_pages_still_need_a_login(): void
    {
        User::factory()->create();

        $this->get(route('tasks.index'))->assertRedirect(route('login'));
    }

    public function test_the_first_account_registers_openly_and_later_ones_need_an_invitation(): void
    {
        $this->post(route('register'), ['username' => 'rik', 'email' => 'rik@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertSame('rik', User::firstOrFail()->username);

        $this->post(route('logout'));
        $this->get(route('register'))->assertOk()->assertSee('By invitation only');
        $this->post(route('register'), ['username' => 'eve', 'email' => 'eve@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertSessionHasErrors('invite');
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_registering_requires_an_email(): void
    {
        $this->post(route('register'), ['username' => 'rik', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_login_with_username_and_password_then_logout(): void
    {
        User::factory()->create(['username' => 'rik', 'password' => 'secret-pass']);

        $this->post(route('login'), ['username' => 'rik', 'password' => 'nope'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->post(route('login'), ['username' => 'rik', 'password' => 'secret-pass'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->get(route('dashboard'))->assertOk()->assertSee('Log out');

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
