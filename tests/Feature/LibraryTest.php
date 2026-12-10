<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Task;
use App\Models\Upload;
use App\Models\User;
use App\Services\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_a_file_can_be_added_with_a_category_and_tags_then_downloaded(): void
    {
        $this->post(route('library.store'), [
            'file' => UploadedFile::fake()->create('Company intro.pdf', 20000, 'application/pdf'),
            'category' => 'Decks',
            'tags' => 'sales, intro',
        ])->assertRedirect(route('library.index'));

        $upload = Upload::sole();
        $this->assertSame(['Company intro', 'Decks', 'Company intro.pdf', $this->user->id], [$upload->title, $upload->category, $upload->original_name, $upload->user_id]);
        $this->assertSame('intro, sales', $upload->tagList());
        Storage::disk('local')->assertExists($upload->path);

        $this->get(route('library.download', $upload))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('library.index'))->assertOk()->assertSee('Company intro')->assertSee('#sales');
    }

    public function test_the_original_image_downloads_instead_of_opening_unless_inline_is_asked(): void
    {
        $upload = $this->imageUpload();

        $this->assertStringStartsWith('attachment', $this->get(route('library.download', $upload))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline', $this->get(route('library.download', ['upload' => $upload, 'inline' => 1]))->headers->get('Content-Disposition'));
    }

    public function test_scripts_and_files_over_100_mb_are_refused(): void
    {
        foreach ([UploadedFile::fake()->create('x.html', 1, 'text/html'), UploadedFile::fake()->create('big.pdf', 102401, 'application/pdf')] as $file) {
            $this->post(route('library.store'), ['file' => $file])->assertSessionHasErrors('file');
        }

        $this->assertSame(0, Upload::count());
    }

    public function test_the_list_filters_by_text_category_and_tag(): void
    {
        $deck = Upload::factory()->create(['user_id' => $this->user->id, 'title' => 'Alpha 100%', 'category' => 'Decks']);
        $deck->syncTagNames('sales');
        Upload::factory()->create(['user_id' => $this->user->id, 'title' => 'Beta 1000', 'category' => 'Proposals']);

        foreach ([['q' => '100%'], ['q' => 'sales'], ['q' => 'deck'], ['category' => 'Decks'], ['tag' => 'sales']] as $filter) {
            $this->get(route('library.index', $filter))->assertSee('Alpha 100%')->assertDontSee('Beta 1000');
        }
    }

    public function test_details_can_be_changed_and_deleting_removes_the_file_and_its_unused_tags(): void
    {
        $upload = Upload::factory()->create(['user_id' => $this->user->id, 'category' => 'Decks']);
        Storage::disk('local')->put($upload->path, 'x');

        $this->put(route('library.update', $upload), ['title' => 'New', 'category' => '', 'tags' => 'only-here'])->assertRedirect(route('library.index'));
        $this->assertNull($upload->refresh()->category);

        Task::factory()->create()->syncTagNames('other');
        $this->assertTrue(Tag::where('name', 'only-here')->exists());
        $this->get(route('tags.show', 'only-here'))->assertSee('New');

        $this->delete(route('library.destroy', $upload))->assertRedirect(route('library.index'));
        $this->assertSame(0, Upload::count());
        $this->assertFalse(Tag::where('name', 'only-here')->exists());
        Storage::disk('local')->assertMissing($upload->path);
    }

    public function test_global_search_finds_uploads(): void
    {
        Upload::factory()->create(['user_id' => $this->user->id, 'title' => 'Quarterly pitch']);

        $this->assertSame(['Upload'], app(SiteSearch::class)->search('pitch')->pluck('type')->all());
    }

    public function test_another_users_upload_is_out_of_reach(): void
    {
        $upload = Upload::factory()->create(['title' => 'Not yours']);

        $this->get(route('library.index'))->assertDontSee('Not yours');
        $this->get(route('library.download', $upload))->assertNotFound();
        $this->delete(route('library.destroy', $upload))->assertNotFound();
    }

    public function test_an_image_can_be_downloaded_in_another_format_and_size(): void
    {
        $upload = $this->imageUpload();

        $png = $this->get(route('library.download', ['upload' => $upload, 'format' => 'png', 'width' => 320]));
        $png->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('attachment; filename="photo-320w.png"', $png->headers->get('Content-Disposition'));
        $this->assertSame([320, 160], array_slice(getimagesizefromstring($png->getContent()), 0, 2));

        $this->get(route('library.download', ['upload' => $upload, 'format' => 'jpg']))->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('library.download', ['upload' => $upload, 'format' => 'webp', 'width' => 320, 'inline' => 1]))
            ->assertHeader('Content-Type', 'image/webp');

        $original = $this->get(route('library.download', ['upload' => $upload, 'format' => 'bmp']));
        $this->assertSame(Storage::disk('local')->get($upload->path), $original->streamedContent());
    }

    public function test_an_image_is_never_enlarged_and_a_pdf_is_never_converted(): void
    {
        $image = $this->get(route('library.download', ['upload' => $this->imageUpload(), 'format' => 'png', 'width' => 2560]));
        $this->assertSame(640, getimagesizefromstring($image->getContent())[0]);

        $pdf = Upload::factory()->create(['user_id' => $this->user->id, 'path' => 'library/doc.pdf']);
        Storage::disk('local')->put($pdf->path, '%PDF-1.4 test');
        $this->assertSame('%PDF-1.4 test', $this->get(route('library.download', ['upload' => $pdf, 'format' => 'png']))->streamedContent());
    }

    public function test_sharing_makes_a_public_page_and_download_that_stop_working_when_unshared(): void
    {
        $upload = $this->imageUpload();
        $this->assertNull($upload->shareUrl());

        $this->post(route('library.share', $upload))->assertRedirect(route('library.edit', $upload));
        $first = $upload->refresh()->share_token;
        $this->get(route('library.edit', $upload))->assertSee($upload->shareUrl());

        auth()->logout();
        $this->get(route('shared.show', $first))->assertOk()->assertSee($upload->title)->assertSee('WEBP')->assertDontSee('Decks');
        $this->get(route('shared.download', ['token' => $first, 'format' => 'jpg', 'width' => 320]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($this->user)->post(route('library.share', $upload));
        $this->assertNotSame($first, $upload->refresh()->share_token);
        auth()->logout();
        $this->get(route('shared.show', $first))->assertNotFound();

        $this->actingAs($this->user)->delete(route('library.unshare', $upload))->assertRedirect();
        auth()->logout();
        $this->get(route('shared.download', $upload->refresh()->share_token ?? 'gone'))->assertNotFound();
    }

    public function test_an_unshared_upload_has_no_public_page_and_another_user_cannot_share_it(): void
    {
        $mine = $this->imageUpload();
        $this->get(route('shared.show', 'guess'))->assertNotFound();

        $theirs = Upload::factory()->create();
        $this->post(route('library.share', $theirs))->assertNotFound();
        $this->assertFalse($theirs->refresh()->isShared());
        $this->assertFalse($mine->isShared());
    }

    private function imageUpload(): Upload
    {
        $upload = Upload::factory()->create(['user_id' => $this->user->id, 'category' => 'Decks', 'path' => 'library/photo.png', 'original_name' => 'photo.png']);
        $image = imagecreatetruecolor(640, 320);
        ob_start();
        imagepng($image);
        Storage::disk('local')->put($upload->path, ob_get_clean());

        return $upload;
    }

    public function test_hashtags_in_the_title_and_description_become_tags_like_reminders_and_tasks(): void
    {
        $this->post(route('library.store'), [
            'file' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
            'title' => 'Logo pack #brand',
            'description' => 'For the #press kit',
            'tags' => 'sales',
        ]);

        $upload = Upload::sole();
        $this->assertSame('Logo pack', $upload->title);
        $this->assertSame('brand, press, sales', $upload->tagList());

        $this->put(route('library.update', $upload), ['title' => 'Logo pack v2 #final', 'tags' => 'brand'])->assertRedirect();
        $this->assertSame('Logo pack v2', $upload->refresh()->title);
        $this->assertSame('brand, final', $upload->tagList());

        $this->get(route('library.edit', $upload))->assertSee('data-hashtags', false)->assertSee(route('tags.show', 'final'), false);
        $this->get(route('library.index'))->assertSee(route('tags.show', 'brand'), false);
    }
}
