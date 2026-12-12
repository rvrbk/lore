<?php

namespace Tests\Feature;

use App\Models\BookingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sitemap_lists_the_public_pages_and_active_booking_types_only(): void
    {
        BookingType::factory()->create(['slug' => 'intro-call', 'is_active' => true]);
        BookingType::factory()->create(['slug' => 'hidden-call', 'is_active' => false]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml')
            ->assertSee(url('/'), false)
            ->assertDontSee(route('login'), false)
            ->assertSee(route('privacy'), false)
            ->assertSee(route('pointy.show', 'intro-call'), false)
            ->assertDontSee('hidden-call');
    }

    public function test_a_booking_page_can_be_indexed(): void
    {
        BookingType::factory()->create(['slug' => 'intro-call', 'is_active' => true]);

        $this->get(route('pointy.show', 'intro-call'))->assertOk()->assertDontSee('noindex', false);
    }

    public function test_the_login_page_is_kept_out_of_the_index(): void
    {
        User::factory()->create();

        $this->get(route('login'))->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }
}
