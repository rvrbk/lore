<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HoursMcpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        Sanctum::actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{error: bool, text: string, data: array<mixed>}
     */
    private function callTool(string $tool, array $arguments = []): array
    {
        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();
        $result = $response->json('result');
        $text = $result['content'][0]['text'] ?? '';

        return ['error' => (bool) ($result['isError'] ?? false) || $response->json('error') !== null, 'text' => $text, 'data' => json_decode($text, true) ?? []];
    }

    public function test_hours_are_managed_and_billed_through_mcp(): void
    {
        $client = $this->callTool('add-client-tool', ['name' => 'Acme Example', 'rate' => '85,00'])['data'];
        $this->assertSame('85,00', $client['rate']);
        $this->callTool('update-client-tool', ['id' => $client['id'], 'rate' => '90']);
        $this->assertSame(['90,00'], array_column($this->callTool('list-clients-tool')['data']['clients'], 'rate'));

        $logged = $this->callTool('log-hours-tool', ['date' => '2026-12-01', 'time' => '2:00', 'description' => 'API work', 'client' => 'acme example', 'request_key' => 'a'])['data'];
        $this->assertSame(['2:00', 'unbilled', '90,00'], [$logged['time'], $logged['state'], $logged['rate']]);
        $admin = $this->callTool('log-hours-tool', ['date' => '2026-12-02', 'time' => '1', 'description' => 'Admin'])['data'];
        $this->assertSame('not_billable', $admin['state']);

        $this->callTool('update-hours-tool', ['id' => $logged['id'], 'time' => '3']);
        $list = $this->callTool('list-hours-tool', ['year' => 2026])['data'];
        $this->assertSame(['4:00', 2], [$list['total'], count($list['entries'])]);

        $summary = $this->callTool('get-hours-summary-tool', ['year' => 2026])['data'];
        $this->assertSame(['4:00', 1225, '270,00'], [$summary['total'], $summary['target_hours'], $summary['unbilled'][0]['amount']]);

        $bill = ['client' => 'Acme Example', 'until' => '2026-12-03', 'date' => '2026-12-03', 'treatment' => 'sale_nl_21', 'category' => '8000', 'paid' => 'unpaid', 'request_key' => 'bill-1'];
        $entry = $this->callTool('bill-hours-tool', $bill)['data'];
        $this->assertSame($entry['id'], $this->callTool('bill-hours-tool', $bill)['data']['id']);
        $this->assertSame(1, JournalEntry::count());
        $this->assertSame('270,00', $entry['lines'][1]['credit']);
        $this->assertSame($entry['id'], TimeEntry::find($logged['id'])->journal_entry_id);
        $this->assertTrue($this->callTool('delete-hours-tool', ['id' => $logged['id']])['error']);

        $this->callTool('delete-hours-tool', ['id' => $admin['id']]);
        $this->assertSame(1, TimeEntry::count());
    }

    public function test_hours_can_be_marked_billed_and_undone(): void
    {
        $this->callTool('add-client-tool', ['name' => 'Acme Example', 'rate' => '85']);
        $id = $this->callTool('log-hours-tool', ['date' => '2026-12-01', 'time' => '1', 'description' => 'Work', 'client' => 'Acme Example'])['data']['id'];

        $this->assertSame(1, $this->callTool('mark-hours-billed-tool', ['client' => 'Acme Example', 'until' => '2026-12-03'])['data']['marked']);
        $this->assertSame('billed', TimeEntry::find($id)->state());

        $this->callTool('mark-hours-billed-tool', ['undo_id' => $id]);
        $this->assertSame('unbilled', TimeEntry::find($id)->state());
    }

    public function test_an_unknown_client_is_refused_not_created(): void
    {
        $result = $this->callTool('log-hours-tool', ['date' => '2026-12-01', 'time' => '1', 'description' => 'Work', 'client' => 'Nobody']);

        $this->assertTrue($result['error']);
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_the_pdf_link_works_once(): void
    {
        $url = $this->callTool('hours-pdf-tool', ['year' => 2026])['data']['download_url'];
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($url)->assertStatus(410);
    }

    public function test_hours_tools_are_not_offered_to_other_users(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $tools = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');

        $this->assertContains('list-pages-tool', $tools);
        $this->assertSame([], preg_grep('/hours|client/', $tools));
    }
}
