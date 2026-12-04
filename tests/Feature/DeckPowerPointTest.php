<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\User;
use App\Support\PdfStyle;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DeckPowerPointTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $slides  layout and body
     * @return array<string, string> the files inside the downloaded .pptx
     */
    private function export(array $slides, PdfStyle $style = PdfStyle::VerbeekUg): array
    {
        $deck = Deck::factory()->create(['title' => 'Team intro', 'style' => $style]);
        foreach ($slides as $position => [$layout, $body]) {
            $deck->slides()->create(['position' => $position + 1, 'layout' => $layout, 'body' => $body]);
        }

        $response = $this->get(route('decks.pptx', $deck))->assertOk()->assertDownload('team-intro.pptx');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }

        return $files;
    }

    public function test_each_slide_carries_its_text_lists_and_tables(): void
    {
        $files = $this->export([
            ['cover', "# Hello there\n\nSubtitle"],
            ['cards', "## Values\n\n### Honest\n- First point\n\n### Fast\n1. Second point"],
            ['text', "| Name | Role |\n|---|---|\n| Ada | Lead |\n\n```\nphp artisan test\n```"],
        ], PdfStyle::JobScout);

        $this->assertArrayNotHasKey('ppt/slides/slide4.xml', $files);
        $this->assertStringContainsString('Hello there', $files['ppt/slides/slide1.xml']);
        $this->assertStringContainsString('job-scout.cv', $files['ppt/slides/slide1.xml']);
        foreach (['Values', 'Honest', 'First point', 'Second point'] as $text) {
            $this->assertStringContainsString($text, $files['ppt/slides/slide2.xml']);
        }
        foreach (['<a:tbl>', 'Ada', 'php artisan test'] as $text) {
            $this->assertStringContainsString($text, $files['ppt/slides/slide3.xml']);
        }
    }

    public function test_uploads_are_embedded_and_other_images_are_skipped_without_fetching(): void
    {
        Storage::disk('local')->put('uploads/abc-shot.jpg', base64_decode(self::JPEG));

        $files = $this->export([['gallery', "### One\n![a](/uploads/abc-shot.jpg)\n\n### Two\n![b](https://example.com/remote.png) ![c](/uploads/gone.png)"]]);

        $pictures = array_filter(array_keys($files), fn (string $name) => str_starts_with($name, 'ppt/media/') && str_ends_with($name, '.jpg'));
        $this->assertCount(1, $pictures);
    }

    public function test_awkward_characters_leave_every_slide_readable(): void
    {
        $files = $this->export([['text', "## Ünï & <b> 🚀\n\n5 < 6 & \"quotes\"\x0B"], ['statement', '']]);

        foreach (['ppt/slides/slide1.xml', 'ppt/slides/slide2.xml'] as $name) {
            $this->assertTrue((new DOMDocument)->loadXML($files[$name]), $name);
        }
        $slide = new DOMDocument;
        $slide->loadXML($files['ppt/slides/slide1.xml']);
        $this->assertStringContainsString('Ünï & ', $slide->textContent);
        $this->assertStringContainsString('🚀', $slide->textContent);
    }
}
