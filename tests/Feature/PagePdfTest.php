<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PagePdfTest extends TestCase
{
    use RefreshDatabase;

    /** A 1x1 JPEG: the one image type dompdf can place without the GD extension. */
    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    private function page(string $body): Page
    {
        return Space::create(['name' => 'Ops'])->pages()->create(['title' => 'Team Handbook', 'body' => $body]);
    }

    public function test_a_page_downloads_as_a_pdf_with_its_uploaded_images_inside(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('uploads/abc-diagram.jpg', base64_decode(self::JPEG));
        $page = $this->page('![Diagram]('.route('uploads.show', 'abc-diagram.jpg').')');

        $response = $this->actingAs(User::factory()->create())->get(route('pages.pdf', $page));

        $response->assertOk()->assertDownload('team-handbook.pdf')->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('/Subtype /Image', $response->getContent());
    }

    public function test_the_printed_content_shows_checkboxes_and_drops_links_to_missing_pages(): void
    {
        $page = $this->page("- [ ] Open item\n- [x] Done item\n\nSee [[Not written yet]].");

        $html = $page->printableHtml();

        $this->assertStringContainsString('☐ Open item', $html);
        $this->assertStringContainsString('☑ Done item', $html);
        $this->assertStringContainsString('See Not written yet.', $html);
    }

    public function test_guests_cannot_download_a_page(): void
    {
        $this->get(route('pages.pdf', $this->page('Secret')))->assertRedirect(route('login'));
    }
}
