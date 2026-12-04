<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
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
}
