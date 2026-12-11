<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\TimeEntry;
use App\Models\Upload;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Hours\HoursLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceSharingTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $acme;

    private User $ada;

    private User $colleague;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');

        $this->acme = Workspace::factory()->customer()->withModules(['clients', 'hours'])->create();
        $this->ada = User::factory()->inWorkspace($this->acme)->create(['username' => 'ada']);
        $this->colleague = User::factory()->inWorkspace($this->acme)->create(['username' => 'cleo']);
        $this->outsider = User::factory()->inWorkspace(Workspace::factory()->customer()->withModules(['clients', 'hours'])->create())->create(['username' => 'otto']);
    }

    /** @return array<string, mixed> */
    private function hoursForm(Client $client, string $time = '1,5'): array
    {
        return ['date' => '2026-12-01', 'time' => $time, 'description' => 'Some work', 'client_id' => $client->id, 'billable' => '1', 'request_key' => fake()->uuid()];
    }

    public function test_an_asset_belongs_to_the_workspace_and_remembers_who_uploaded_it(): void
    {
        Storage::fake('local');

        $this->actingAs($this->ada)->post(route('library.store'), ['file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')])->assertRedirect();

        $upload = Upload::sole();
        $this->assertSame($this->acme->id, $upload->workspace_id);
        $this->assertSame($this->ada->id, $upload->user_id);
    }

    public function test_members_share_the_assets_of_their_workspace_and_nobody_else_does(): void
    {
        $upload = Upload::factory()->create(['user_id' => $this->ada->id, 'title' => 'Zebra brief']);

        $this->actingAs($this->colleague)->get(route('library.index'))->assertSee('Zebra brief');
        $this->get(route('library.edit', $upload))->assertOk();

        $this->actingAs($this->outsider)->get(route('library.index'))->assertDontSee('Zebra brief');
        $this->get(route('library.edit', $upload))->assertNotFound();
        $this->delete(route('library.destroy', $upload))->assertNotFound();
        $this->assertNotNull($upload->fresh());
    }

    public function test_the_assistant_only_lists_the_assets_of_its_workspace(): void
    {
        Upload::factory()->create(['user_id' => $this->ada->id, 'title' => 'Zebra brief']);

        Sanctum::actingAs($this->colleague);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-uploads-tool', 'arguments' => []]])->assertSee('Zebra brief');

        Sanctum::actingAs($this->outsider);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-uploads-tool', 'arguments' => []]])->assertDontSee('Zebra brief');
    }

    public function test_an_image_pasted_into_a_page_is_only_served_to_its_workspace(): void
    {
        Storage::fake('local');

        $url = $this->actingAs($this->ada)->postJson(route('uploads.store'), ['file' => UploadedFile::fake()->create('shot.pdf', 20, 'application/pdf')])->assertOk()->json('url');

        Storage::disk('local')->assertExists('uploads/'.$this->acme->id.'/'.basename($url));
        $this->actingAs($this->colleague)->get($url)->assertOk();
        $this->actingAs($this->outsider)->get($url)->assertNotFound();
    }

    public function test_images_from_before_workspaces_belong_to_the_operator_workspace_only(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('uploads/legacy-image.txt', 'old');

        $this->actingAs(User::factory()->create())->get('/uploads/legacy-image.txt')->assertOk();
        $this->actingAs($this->ada)->get('/uploads/legacy-image.txt')->assertNotFound();
    }

    public function test_a_client_is_shared_by_the_workspace_and_owned_by_the_member_who_added_it(): void
    {
        $client = app(HoursLog::class)->addClient($this->ada, ['name' => 'Globex', 'rate' => 8500]);

        $this->assertSame($this->ada->id, $client->user_id);
        $this->assertSame($this->acme->id, $client->workspace_id);
        $this->actingAs($this->colleague)->get(route('clients.index'))->assertSee('Globex')->assertSee('by ada');
        $this->actingAs($this->outsider)->get(route('clients.index'))->assertDontSee('Globex');
    }

    public function test_the_assistant_only_lists_the_clients_of_its_workspace(): void
    {
        Client::factory()->create(['user_id' => $this->ada->id, 'name' => 'Globex']);

        Sanctum::actingAs($this->colleague);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-clients-tool', 'arguments' => []]])->assertSee('Globex');

        Sanctum::actingAs($this->outsider);
        $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-clients-tool', 'arguments' => []]])->assertDontSee('Globex');
    }

    public function test_a_client_name_is_unique_inside_a_workspace_but_may_repeat_in_another(): void
    {
        $hours = app(HoursLog::class);
        $hours->addClient($this->ada, ['name' => 'Globex', 'rate' => 8500]);

        $this->assertNotNull($hours->addClient($this->outsider, ['name' => 'Globex', 'rate' => 8500]));

        $this->expectException(ValidationException::class);
        $hours->addClient($this->colleague, ['name' => 'globex', 'rate' => 8500]);
    }

    public function test_any_member_can_log_hours_for_a_client_of_the_workspace_but_an_outsider_cannot(): void
    {
        $client = Client::factory()->create(['user_id' => $this->ada->id, 'rate' => 8500]);

        $this->actingAs($this->colleague)->post(route('hours.store'), $this->hoursForm($client))->assertSessionHasNoErrors();
        $this->assertSame($this->colleague->id, TimeEntry::withoutGlobalScopes()->sole()->user_id);

        $this->actingAs($this->outsider)->post(route('hours.store'), $this->hoursForm($client))->assertSessionHasErrors('client_id');
        $this->assertSame(1, TimeEntry::withoutGlobalScopes()->count());
    }

    public function test_hours_stay_personal_but_the_workspace_total_adds_up_every_member(): void
    {
        $client = Client::factory()->create(['user_id' => $this->ada->id, 'rate' => 8500]);
        TimeEntry::factory()->create(['user_id' => $this->ada->id, 'client_id' => $client->id, 'minutes' => 120, 'description' => 'Ada secret work']);
        TimeEntry::factory()->create(['user_id' => $this->colleague->id, 'client_id' => $client->id, 'minutes' => 90]);
        TimeEntry::factory()->create(['user_id' => $this->outsider->id, 'minutes' => 600]);

        $summary = app(HoursLog::class)->summary($this->ada, 2026);

        $this->assertSame(120, $summary['minutes']);
        $this->assertSame(210, $summary['workspace_minutes']);
        $this->assertSame([['name' => 'ada', 'minutes' => 120], ['name' => 'cleo', 'minutes' => 90]], $summary['members']);

        $this->actingAs($this->colleague)->get(route('hours.index'))->assertOk()
            ->assertSee('Your workspace worked 3:30')->assertDontSee('Ada secret work');
    }

    public function test_the_hours_page_stays_quiet_about_the_workspace_when_there_is_one_member(): void
    {
        TimeEntry::factory()->create(['user_id' => $this->outsider->id, 'minutes' => 60]);

        $this->actingAs($this->outsider)->get(route('hours.index'))->assertOk()->assertDontSee('Your workspace worked');
    }

    public function test_the_assistants_hours_summary_includes_the_workspace_total(): void
    {
        TimeEntry::factory()->create(['user_id' => $this->ada->id, 'minutes' => 120]);
        TimeEntry::factory()->create(['user_id' => $this->colleague->id, 'minutes' => 60]);
        Sanctum::actingAs($this->ada);

        $response = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get-hours-summary-tool', 'arguments' => ['year' => 2026]]]);

        $data = json_decode($response->json('result.content.0.text'), true);
        $this->assertSame('2:00', $data['total']);
        $this->assertSame('3:00', $data['workspace_total']);
        $this->assertSame('cleo', $data['members'][1]['name']);
    }
}
