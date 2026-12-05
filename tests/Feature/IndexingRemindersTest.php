<?php

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexingRemindersTest extends TestCase
{
    use RefreshDatabase;

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->keyFile = tempnam(sys_get_temp_dir(), 'gsc');
        file_put_contents($this->keyFile, json_encode(['client_email' => 'gsc@example.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['services.google_analytics' => ['credentials' => $this->keyFile]]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $states  Coverage state by path.
     */
    private function fakeSite(array $states): void
    {
        $locations = implode('', array_map(fn (string $path) => "<url><loc>https://shop.test{$path}</loc></url>", array_keys($states)));

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:shop.test']]]),
            'shop.test/sitemap.xml' => Http::response('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$locations.'</urlset>'),
            'searchconsole.googleapis.com/*' => function ($request) use ($states) {
                $state = $states[parse_url($request['inspectionUrl'], PHP_URL_PATH)];

                return Http::response(['inspectionResult' => ['indexStatusResult' => ['verdict' => $state === 'Submitted and indexed' ? 'PASS' : 'NEUTRAL', 'coverageState' => $state]]]);
            },
        ]);
    }

    public function test_the_admin_is_reminded_of_the_urls_worth_requesting(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Monitor::factory()->create(['name' => 'Shop', 'url' => 'https://shop.test/']);
        $this->fakeSite(['/indexed' => 'Submitted and indexed', '/new' => 'URL is unknown to Google', '/moved' => 'Page with redirect']);

        $this->artisan('search-console:indexing-reminders')->assertSuccessful();

        $reminder = Reminder::sole();
        $this->assertSame($admin->id, $reminder->user_id);
        $this->assertSame('Request indexing: 1 URL', $reminder->title);
        $this->assertStringContainsString('https://shop.test/new', $reminder->notes);
        $this->assertStringNotContainsString('https://shop.test/indexed', $reminder->notes);
        $this->assertStringNotContainsString('https://shop.test/moved', $reminder->notes);
    }

    public function test_an_open_reminder_is_not_doubled_and_the_next_one_moves_on_to_other_urls(): void
    {
        User::factory()->create(['role' => User::ROLE_ADMIN]);
        Monitor::factory()->create(['url' => 'https://shop.test/']);
        $this->fakeSite(array_fill_keys(array_map(fn (int $n) => "/page-{$n}", range(1, 12)), 'Discovered - currently not indexed'));

        $this->artisan('search-console:indexing-reminders');
        $this->artisan('search-console:indexing-reminders');
        $first = Reminder::sole();
        $this->assertStringNotContainsString('https://shop.test/page-11', $first->notes);

        $this->assertSame('Request indexing: 10 URLs', $first->title);
        $first->complete();
        $this->travel(1)->days();
        $this->artisan('search-console:indexing-reminders');

        $next = Reminder::open()->sole();
        $this->assertStringContainsString('https://shop.test/page-11', $next->notes);
        $this->assertStringNotContainsString("https://shop.test/page-2\n", $next->notes);
    }
}
