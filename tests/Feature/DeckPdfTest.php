<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\User;
use App\Support\PdfStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeckPdfTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    /** A 2x2 animated WebP: getimagesize reads it, but GD cannot decode it. */
    private const ANIMATED_WEBP = 'UklGRsAAAABXRUJQVlA4WAoAAAACAAAAAQAAAQAAQU5JTQYAAAD/////AABBTk1GSAAAAAAAAAAAAAEAAAEAAGQAAAJWUDggMAAAANABAJ0BKgIAAgACADQloAJ0ugH4AAOwAP7wxAv/ILlhdcjX/yA/5Af8gP/48gAAAEFOTUZEAAAAAAAAAAAAAQAAAQAAZAAAAFZQOCAsAAAAlAEAnQEqAgACAAAANCWgAnS6AAOYAP75k2//kB//kB//kB//ID/iF3sgMAA=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $slides  layout and body
     */
    private function deck(array $slides, PdfStyle $style = PdfStyle::VerbeekUg): Deck
    {
        $deck = Deck::factory()->create(['title' => 'Team intro', 'style' => $style]);
        foreach ($slides as $position => [$layout, $body]) {
            $deck->slides()->create(['position' => $position + 1, 'layout' => $layout, 'body' => $body]);
        }

        return $deck;
    }

    private function pdf(Deck $deck): string
    {
        $response = $this->get(route('decks.pdf', $deck))
            ->assertOk()->assertDownload('team-intro.pdf')->assertHeader('Content-Type', 'application/pdf');

        return $response->getContent();
    }

    public function test_a_deck_downloads_with_one_landscape_page_per_slide(): void
    {
        $long = str_repeat("A long paragraph that fills the slide well past its bottom edge.\n\n", 60);
        $cards = "## Values\n\n".implode("\n\n", array_map(fn (int $n) => "### Card {$n}\n{$long}", range(1, 6)));

        $content = $this->pdf($this->deck([['cover', '# Hi'], ['text', $long], ['cards', $cards], ['statement', 'Done']]));

        $this->assertSame(4, preg_match_all('/\/Type \/Page\b/', $content));
        $this->assertMatchesRegularExpression('/\/MediaBox \[0\.0+ 0\.0+ 960\.0+ 540\.0+\]/', $content);
    }

    public function test_uploaded_images_are_inside_and_unreadable_ones_do_not_stop_the_download(): void
    {
        Storage::disk('local')->put('uploads/abc-shot.jpg', base64_decode(self::JPEG));
        Storage::disk('local')->put('uploads/anim.webp', base64_decode(self::ANIMATED_WEBP));

        $content = $this->pdf($this->deck([['gallery', "### One\n![a](/uploads/abc-shot.jpg)\n\n### Two\n![b](/uploads/anim.webp)"]]));

        $this->assertStringContainsString('/Subtype /Image', $content);
    }

    public function test_every_style_and_an_empty_deck_download(): void
    {
        foreach (PdfStyle::cases() as $style) {
            $this->pdf($this->deck([['steps', "### One\nGo"]], $style));
        }
        $this->pdf($this->deck([]));
    }

    public function test_the_deck_screens_link_to_the_download(): void
    {
        $deck = $this->deck([['text', 'Hello']]);

        $this->get(route('decks.edit', $deck))->assertSee(route('decks.pdf', $deck), false);
        $this->withoutVite()->get(route('decks.present', $deck))->assertSee(route('decks.pdf', $deck), false);
    }

    public function test_guests_cannot_download_a_deck(): void
    {
        $deck = $this->deck([]);
        auth()->logout();

        $this->get(route('decks.pdf', $deck))->assertRedirect(route('login'));
    }
}
