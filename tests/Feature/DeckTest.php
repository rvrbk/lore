<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
use App\Models\User;
use App\Support\Deck;
use App\Support\PdfStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeckTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $body, string $title = 'Intro deck', ?Space $space = null): Page
    {
        $space ??= Space::firstOrCreate(['slug' => 'business'], ['name' => 'Business']);

        return $space->pages()->create(['title' => $title, 'body' => $body]);
    }

    public function test_only_a_page_starting_with_a_deck_line_is_a_deck(): void
    {
        $this->assertNull(Deck::from($this->page("# Notes\n\ndeck: lore")));
        $this->assertSame(PdfStyle::JobScout, Deck::from($this->page("deck: job-scout\n# Hi"))->style);
        $this->assertSame(PdfStyle::VerbeekUg, Deck::from($this->page("deck: nonsense\n# Hi"))->style);
    }

    public function test_separator_lines_split_slides_but_not_inside_code_fences(): void
    {
        $slides = Deck::from($this->page("deck: lore\r\n---\r\n# One\r\n---\r\n```\r\n---\r\n```\r\n---\r\n"))->slides();

        $this->assertCount(2, $slides);
        $this->assertStringContainsString('<code>---', $slides[1]['intro']);
    }

    public function test_leading_settings_choose_the_layout_and_other_lines_stay_content(): void
    {
        $slides = Deck::from($this->page("deck: lore\n---\n\nlayout: statement\n\nBig idea\n---\nlayout: wobble\n\nx\n---\nNote: call them"))->slides();

        $this->assertSame(['statement', 'text', 'text'], array_column($slides, 'layout'));
        $this->assertStringNotContainsString('layout:', $slides[0]['intro']);
        $this->assertStringContainsString('Note: call them', $slides[2]['intro']);
    }

    public function test_sections_are_split_on_third_level_headings(): void
    {
        $slide = Deck::from($this->page("deck: lore\nlayout: cards\n\n# Values\n\n### A\none\n\n### B\ntwo"))->slides()[0];

        $this->assertStringContainsString('Values', $slide['intro']);
        $this->assertCount(2, $slide['sections']);
        $this->assertStringContainsString('<h3>B</h3>', $slide['sections'][1]);
    }

    public function test_an_included_page_supplies_the_slide_and_follows_later_edits(): void
    {
        $vision = $this->page('Old idea', 'Vision');
        $deck = $this->page("deck: lore\ninclude: vision\n\nExtra line");

        $intro = Deck::from($deck)->slides()[0]['intro'];
        $this->assertStringContainsString('<h2>Vision</h2>', $intro);
        $this->assertMatchesRegularExpression('/Old idea.*Extra line/s', $intro);

        $vision->update(['body' => 'New idea']);
        $this->assertStringContainsString('New idea', Deck::from($deck)->slides()[0]['intro']);
    }

    public function test_a_missing_include_is_named_and_the_same_space_wins(): void
    {
        $this->page('From elsewhere', 'Vision', Space::create(['name' => 'Other']));
        $this->page('From business', 'Vision');
        $slides = Deck::from($this->page("deck: lore\ninclude: Vision\n---\ninclude: Nowhere"))->slides();

        $this->assertStringContainsString('From business', $slides[0]['intro']);
        $this->assertStringContainsString('Missing page: Nowhere', $slides[1]['intro']);
    }

    public function test_a_deck_page_offers_present_and_renders_its_slides(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $deck = $this->page("deck: job-scout\n---\nlayout: cover\n\n# Hello there\n---\nlayout: cards\n\n### One\n1");

        $this->get(route('pages.show', $deck))->assertOk()->assertSee(route('pages.deck', $deck))->assertDontSee('Export PDF');
        $this->get(route('pages.deck', $deck))->assertOk()
            ->assertSee('layout-cover', false)->assertSee('layout-cards', false)
            ->assertSee('Hello there')->assertSee('job-scout.cv')->assertSee('Save as PDF');
    }

    public function test_raw_html_in_a_slide_is_stripped(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());

        $this->get(route('pages.deck', $this->page("deck: lore\n\n<script>alert(1)</script>")))
            ->assertOk()->assertDontSee('<script>alert(1)', false);
    }

    public function test_an_ordinary_page_has_no_deck(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $page = $this->page('Just notes');

        $this->get(route('pages.deck', $page))->assertNotFound();
        $this->get(route('pages.show', $page))->assertSee('Export PDF')->assertDontSee('>Present<', false);
    }

    public function test_guests_cannot_open_a_deck(): void
    {
        $this->get(route('pages.deck', $this->page('deck: lore')))->assertRedirect(route('login'));
    }

    public function test_the_deck_template_is_a_working_deck(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $space = Space::create(['name' => 'Ops']);

        $this->get(route('pages.create', [$space, 'template' => 'deck']))->assertOk()->assertSee('deck: verbeek-ug');

        $deck = Deck::from($this->page(Page::TEMPLATES['deck']['body'] ?? '', 'From template', $space));
        $this->assertSame(['cover', 'statement', 'cards', 'columns'], array_column($deck?->slides() ?? [], 'layout'));
    }

    public function test_only_the_side_by_side_layouts_split_a_slide_into_sections(): void
    {
        $slides = Deck::from($this->page("deck: lore\n## History\n\n### 2006\nStart\n---\nlayout: statement\n\n### Big\nidea"))->slides();

        $this->assertSame([[], []], array_column($slides, 'sections'));
        $this->assertStringContainsString('<h3>2006</h3>', $slides[0]['intro']);
    }
}
