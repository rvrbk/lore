<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JobScoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_has_no_job_scout_tile_and_does_not_call_job_scout(): void
    {
        config(['services.job_scout' => ['url' => 'https://scout.test', 'token' => 'secret']]);
        Cache::flush();
        $this->actingAs(User::factory()->create(['job_scout_email' => 'me@example.com']));
        Http::fake();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('New vacancies');

        Http::assertNothingSent();
    }
}
