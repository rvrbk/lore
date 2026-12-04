<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\LedgerEntry;
use App\Support\SlideRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlideRendererTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_slide_shows_its_ledger_entry_then_its_own_text_and_follows_edits(): void
    {
        $entry = LedgerEntry::factory()->create(['title' => 'Vision', 'body' => 'Old idea']);
        $deck = Deck::factory()->create();
        $deck->slides()->create(['position' => 1, 'layout' => 'text', 'ledger_entry_id' => $entry->id, 'body' => 'Extra line']);

        $intro = SlideRenderer::render($deck)[0]['intro'];
        $this->assertStringContainsString('<h2>Vision</h2>', $intro);
        $this->assertMatchesRegularExpression('/Old idea.*Extra line/s', $intro);

        $entry->update(['body' => 'New idea']);
        $this->assertStringContainsString('New idea', SlideRenderer::render($deck->fresh())[0]['intro']);
    }

    public function test_only_side_by_side_layouts_split_on_third_level_headings(): void
    {
        $deck = Deck::factory()->create();
        $body = "## Values\r\n\r\n### A\r\none\r\n\r\n### B\r\ntwo";
        $deck->slides()->create(['position' => 2, 'layout' => 'text', 'body' => $body]);
        $deck->slides()->create(['position' => 1, 'layout' => 'cards', 'body' => $body]);

        [$cards, $text] = SlideRenderer::render($deck);

        $this->assertSame('cards', $cards['layout']);
        $this->assertCount(2, $cards['sections']);
        $this->assertSame([], $text['sections']);
        $this->assertStringContainsString('<h3>A</h3>', $text['intro']);
    }

    public function test_a_heading_inside_a_code_fence_does_not_start_a_section(): void
    {
        $deck = Deck::factory()->create();
        $deck->slides()->create(['position' => 1, 'layout' => 'cards', 'body' => "### Real\n```\n```php\n### not a heading\n```"]);

        $this->assertCount(1, SlideRenderer::render($deck)[0]['sections']);
    }
}
