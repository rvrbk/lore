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
}
