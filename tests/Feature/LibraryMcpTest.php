<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LibraryMcpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{error: bool, data: array<string, mixed>}
     */
    private function callTool(string $tool, array $arguments = []): array
    {
        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();

        return [
            'error' => (bool) $response->json('result.isError') || $response->json('error') !== null,
            'data' => json_decode($response->json('result.content.0.text') ?? '', true) ?? [],
        ];
    }

    public function test_an_upload_link_takes_one_good_file(): void
    {
        $url = $this->callTool('add-upload-tool', ['title' => 'Intro', 'category' => 'Decks', 'tags' => ['sales']])['data']['upload_url'];
        $this->assertSame(0, Upload::count());

        $this->postJson($url, ['file' => UploadedFile::fake()->create('x.html', 1, 'text/html')])->assertUnprocessable();
        $this->postJson($url, ['file' => UploadedFile::fake()->create('intro.pptx', 50)])->assertOk();
        $this->postJson($url, ['file' => UploadedFile::fake()->create('intro.pptx', 50)])->assertGone();

        $upload = Upload::sole();
        $this->assertSame(['Intro', 'Decks', $this->user->id, 'sales'], [$upload->title, $upload->category, $upload->user_id, $upload->tagList()]);
    }

    public function test_uploads_can_be_searched_read_changed_and_deleted(): void
    {
        $upload = Upload::factory()->create(['user_id' => $this->user->id, 'title' => 'Pitch', 'category' => 'Decks']);
        Storage::disk('local')->put($upload->path, 'content');

        $this->assertSame([$upload->id], array_column($this->callTool('list-uploads-tool', ['query' => 'pit'])['data']['uploads'], 'id'));
        $this->assertSame([], $this->callTool('list-uploads-tool', ['category' => 'Other'])['data']['uploads']);

        $url = $this->callTool('get-upload-tool', ['id' => $upload->id])['data']['download_url'];
        $this->get($url)->assertOk();

        $changed = $this->callTool('update-upload-tool', ['id' => $upload->id, 'tags' => ['new']])['data'];
        $this->assertSame(['Pitch', 'Decks', ['new']], [$changed['title'], $changed['category'], $changed['tags']]);

        $this->assertNull($this->callTool('update-upload-tool', ['id' => $upload->id, 'category' => ''])['data']['category']);

        $this->callTool('delete-upload-tool', ['id' => $upload->id]);
        $this->assertSame(0, Upload::count());
        Storage::disk('local')->assertMissing($upload->path);
    }

    public function test_another_users_upload_is_out_of_reach(): void
    {
        $upload = Upload::factory()->create();

        $this->assertSame([], $this->callTool('list-uploads-tool')['data']['uploads']);
        foreach (['get-upload-tool', 'update-upload-tool', 'delete-upload-tool'] as $tool) {
            $this->assertTrue($this->callTool($tool, ['id' => $upload->id])['error']);
        }
        $this->assertSame(1, Upload::withoutGlobalScopes()->count());
    }

    public function test_a_changed_download_link_is_refused(): void
    {
        $upload = Upload::factory()->create(['user_id' => $this->user->id]);
        $url = $this->callTool('get-upload-tool', ['id' => $upload->id])['data']['download_url'];

        $this->get(str_replace('/'.$upload->id.'?', '/'.($upload->id + 1).'?', $url))->assertForbidden();
    }
}
