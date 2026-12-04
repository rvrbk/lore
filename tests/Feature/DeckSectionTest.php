<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\LedgerEntry;
use App\Models\Space;
use App\Models\User;
use App\Support\PdfStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeckSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs($this->user = User::factory()->create());
    }

    public function test_a_deck_is_built_from_forms_and_presented(): void
    {
        $entry = LedgerEntry::factory()->create(['title' => 'Vision', 'body' => 'Make it easy']);
        $this->post(route('decks.store'), ['title' => 'Intro', 'style' => 'job-scout'])->assertRedirect();
        $deck = Deck::sole();
        $this->assertSame([PdfStyle::JobScout, $this->user->id], [$deck->style, $deck->created_by]);

        $this->post(route('decks.slides.store', $deck), ['layout' => 'cover', 'ledger_entry_id' => $entry->id, 'body' => '<script>alert(1)</script>'])->assertRedirect();

        $this->get(route('decks.index'))->assertOk()->assertSee('Intro');
        $this->get(route('decks.edit', $deck))->assertOk()->assertSee('Vision')->assertSee(route('decks.present', [$deck, 'print' => 1]), false);
        $this->get(route('decks.present', $deck))->assertOk()
            ->assertSee('layout-cover', false)->assertSee('Make it easy')->assertSee('job-scout.cv')
            ->assertDontSee('<script>alert(1)', false);
    }

    public function test_the_deck_page_guards_unsaved_edits_and_keeps_refused_text(): void
    {
        $deck = Deck::factory()->create();
        $slide = $deck->slides()->create(['position' => 1, 'layout' => 'text', 'body' => 'Saved']);

        $this->from(route('decks.edit', $deck))->followingRedirects()
            ->put(route('decks.slides.update', [$deck, $slide]), ['_slide' => $slide->id, 'layout' => 'text', 'ledger_entry_id' => 999, 'body' => 'Typed but refused'])
            ->assertSee('data-unsaved-guard', false)->assertSee('Typed but refused');
    }

    public function test_slides_can_be_edited_reordered_and_removed(): void
    {
        $deck = Deck::factory()->create();
        foreach (['text', 'cards'] as $layout) {
            $this->post(route('decks.slides.store', $deck), ['layout' => $layout]);
        }
        [$first, $second] = $deck->slides()->get()->all();
        $order = fn () => $deck->slides()->pluck('layout')->all();

        $this->post(route('decks.slides.move', [$deck, $first]), ['direction' => 'up']);
        $this->post(route('decks.slides.move', [$deck, $second]), ['direction' => 'down']);
        $this->assertSame(['text', 'cards'], $order());

        $this->post(route('decks.slides.move', [$deck, $second]), ['direction' => 'up']);
        $this->assertSame(['cards', 'text'], $order());

        $this->put(route('decks.slides.update', [$deck, $first]), ['layout' => 'statement', 'body' => 'Big']);
        $this->assertSame(['cards', 'statement'], $order());
        $this->put(route('decks.slides.update', [$deck, $first]), ['layout' => 'wobble'])->assertSessionHasErrors('layout');

        $this->delete(route('decks.slides.destroy', [$deck, $second]));
        $this->assertSame(['statement'], $order());
    }

    public function test_a_slide_cannot_be_changed_through_another_deck(): void
    {
        $slide = Deck::factory()->create()->slides()->create(['position' => 1, 'layout' => 'text']);
        $other = Deck::factory()->create();

        $this->put(route('decks.slides.update', [$other, $slide]), ['layout' => 'cover'])->assertNotFound();
        $this->delete(route('decks.slides.destroy', [$other, $slide]))->assertNotFound();
        $this->assertSame('text', $slide->fresh()->layout);
    }

    public function test_duplicating_a_deck_gives_an_independent_copy(): void
    {
        $deck = Deck::factory()->create(['title' => 'Intro']);
        $deck->slides()->create(['position' => 1, 'layout' => 'text', 'body' => 'Original']);

        $this->post(route('decks.duplicate', $deck))->assertRedirect();

        $copy = Deck::latest('id')->first();
        $this->assertSame('Intro (copy)', $copy->title);
        $copy->slides()->first()->update(['body' => 'Changed']);
        $this->assertSame('Original', $deck->slides()->first()->body);

        $this->delete(route('decks.destroy', $copy));
        $this->assertSame(1, Deck::count());
    }

    public function test_wiki_pages_are_no_longer_decks(): void
    {
        $page = Space::create(['name' => 'Ops'])->pages()->create(['title' => 'Old', 'body' => 'deck: lore']);

        $this->get(route('pages.show', $page))->assertSee('Export PDF')->assertDontSee('>Present<', false);
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $deck = Deck::factory()->create();
        auth()->logout();

        $this->get(route('decks.present', $deck))->assertRedirect(route('login'));
    }
}
