<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_an_entry_can_be_added_edited_and_listed(): void
    {
        $this->post(route('decks.ledger.store'), ['title' => 'Vision', 'body' => 'First'])->assertRedirect(route('decks.ledger.index'));
        $entry = LedgerEntry::sole();
        $this->get(route('decks.ledger.edit', $entry))->assertOk()->assertSee('First');

        $this->put(route('decks.ledger.update', $entry), ['title' => 'Our vision', 'body' => 'Second'])->assertRedirect();

        $this->assertSame('Second', $entry->fresh()->body);
        $this->get(route('decks.ledger.index'))->assertOk()->assertSee('Our vision');
    }

    public function test_titles_are_unique_and_required(): void
    {
        LedgerEntry::factory()->create(['title' => 'Vision']);

        $this->post(route('decks.ledger.store'), ['title' => 'Vision'])->assertSessionHasErrors('title');
        $this->post(route('decks.ledger.store'), ['title' => ''])->assertSessionHasErrors('title');
        $this->assertSame(1, LedgerEntry::count());
    }

    public function test_entries_can_be_reordered(): void
    {
        $this->post(route('decks.ledger.store'), ['title' => 'A']);
        $this->post(route('decks.ledger.store'), ['title' => 'B']);

        $this->post(route('decks.ledger.move', LedgerEntry::firstWhere('title', 'B')), ['direction' => 'up']);

        $this->assertSame(['B', 'A'], LedgerEntry::orderBy('position')->pluck('title')->all());
    }

    public function test_an_entry_in_use_is_kept_and_the_deck_is_named(): void
    {
        $unused = LedgerEntry::factory()->create();
        $used = LedgerEntry::factory()->create();
        Deck::factory()->create(['title' => 'Partner pitch'])->slides()->create(['position' => 1, 'layout' => 'text', 'ledger_entry_id' => $used->id]);

        $this->delete(route('decks.ledger.destroy', $unused));
        $this->followingRedirects()->delete(route('decks.ledger.destroy', $used))->assertSee('Partner pitch');

        $this->assertModelMissing($unused);
        $this->assertModelExists($used);
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        auth()->logout();

        $this->get(route('decks.ledger.index'))->assertRedirect(route('login'));
    }
}
