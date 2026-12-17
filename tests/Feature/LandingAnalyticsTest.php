<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create();
    }

    public function test_landing_page_has_no_analytics_tag_outside_production(): void
    {
        $this->get('/')->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_landing_page_loads_google_analytics_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')
            ->assertOk()
            ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-VDCHVHY4X1', false);
    }
}
