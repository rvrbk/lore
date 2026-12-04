<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeckMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create());
    }

    /**
     * Call a tool through the HTTP endpoint and return the decoded JSON it answered with.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function callTool(string $tool, array $arguments = []): array
    {
        $response = $this->postJson('/mcp/lore', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ])->assertOk();

        $result = $response->json('result');
        $text = $result['content'][0]['text'] ?? '';

        return ['error' => (bool) ($result['isError'] ?? false) || $response->json('error') !== null, 'text' => $text, 'data' => json_decode($text, true) ?? [], 'raw' => $response->json()];
    }

    public function test_ledger_entries_can_be_saved_and_listed(): void
    {
        $id = $this->callTool('save-ledger-fact-tool', ['title' => 'Vision', 'body' => 'First'])['data']['id'];
        $this->callTool('save-ledger-fact-tool', ['id' => $id, 'title' => 'Vision', 'body' => 'Second']);

        $this->assertSame([['id' => $id, 'title' => 'Vision', 'body' => 'Second']], $this->callTool('list-ledger-tool')['data']['entries']);
        $this->assertTrue($this->callTool('save-ledger-fact-tool', ['title' => 'Vision', 'body' => 'Again'])['error']);
        $this->assertSame(1, LedgerEntry::count());
    }

    public function test_decks_can_be_created_read_and_rewritten(): void
    {
        $entry = LedgerEntry::factory()->create();
        $id = $this->callTool('create-deck-tool', ['title' => 'Intro', 'slides' => [['layout' => 'cover', 'body' => '# Hi'], ['layout' => 'text', 'entry_id' => $entry->id]]])['data']['id'];

        $deck = $this->callTool('get-deck-tool', ['id' => $id])['data'];
        $this->assertSame('verbeek-ug', $deck['style']);
        $this->assertSame([['layout' => 'cover', 'entry_id' => null, 'body' => '# Hi'], ['layout' => 'text', 'entry_id' => $entry->id, 'body' => null]], $deck['slides']);
        $this->assertSame(route('decks.edit', $id), $deck['edit_url']);

        $this->callTool('update-deck-tool', ['id' => $id, 'style' => 'lore', 'slides' => [['layout' => 'statement', 'body' => 'Only']]]);
        $this->assertSame([['id' => $id, 'title' => 'Intro', 'style' => 'lore', 'slides' => 1]], $this->callTool('list-decks-tool')['data']['decks']);
    }

    public function test_a_bad_slide_is_refused_and_the_deck_is_left_alone(): void
    {
        $deck = Deck::factory()->create();
        $deck->slides()->create(['position' => 1, 'layout' => 'text', 'body' => 'Keep me']);

        foreach ([['layout' => 'wobble'], ['layout' => 'text', 'entry_id' => 999]] as $bad) {
            $this->assertTrue($this->callTool('update-deck-tool', ['id' => $deck->id, 'slides' => [$bad]])['error']);
        }

        $this->assertSame(['Keep me'], $deck->slides()->pluck('body')->all());
    }

    public function test_the_deck_tools_are_listed_without_a_delete(): void
    {
        $names = collect($this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name');

        foreach (['list-ledger-tool', 'save-ledger-fact-tool', 'list-decks-tool', 'get-deck-tool', 'create-deck-tool', 'update-deck-tool'] as $tool) {
            $this->assertContains($tool, $names);
        }
        $this->assertEmpty($names->filter(fn (string $name) => str_contains($name, 'delete') && (str_contains($name, 'deck') || str_contains($name, 'ledger'))));
    }
}
