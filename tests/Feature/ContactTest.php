<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\Prospect;
use App\Models\Reminder;
use App\Models\Upload;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Contacts\ContactRoles;
use App\Services\Prospects\ProspectConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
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

    public function test_a_contact_is_added_with_tags_and_the_same_email_is_refused(): void
    {
        $this->actingAs($this->admin)->post(route('contacts.store'), [
            'name' => 'Confidence Diviport', 'type' => 'consultant', 'email' => 'Melody@Example.com', 'linkedin_url' => 'https://www.linkedin.com/in/confidence-diviport', 'tags' => 'consulting, strategy',
        ])->assertRedirect();

        $contact = Contact::firstOrFail();
        $this->assertSame('melody@example.com', $contact->email);
        $this->assertSame(['consulting', 'strategy'], $contact->tags->pluck('name')->all());
        $this->assertSame($this->admin->workspace_id, $contact->workspace_id);

        $this->post(route('contacts.store'), ['name' => 'Someone else', 'type' => 'network', 'email' => 'melody@EXAMPLE.com'])->assertSessionHasErrors('email');
        $this->post(route('contacts.store'), ['name' => 'Bad link', 'type' => 'network', 'linkedin_url' => 'https://example.com/x'])->assertSessionHasErrors('linkedin_url');
        $this->assertSame(1, Contact::count());
    }

    public function test_the_list_filters_on_search_type_tag_role_and_due_follow_up(): void
    {
        $this->actingAs($this->admin);
        $consultant = Contact::factory()->type('consultant')->create(['name' => 'Ada Consultant', 'follow_up_on' => today()->subDay()]);
        $consultant->syncTagNames('strategy');
        $supplier = Contact::factory()->type('supplier')->create(['name' => 'Sam Supplier']);
        Client::factory()->create(['contact_id' => $supplier->id]);

        $this->get(route('contacts.index'))->assertSee('Ada Consultant')->assertSee('Sam Supplier');
        $this->get(route('contacts.index', ['q' => 'ada']))->assertSee('Ada Consultant')->assertDontSee('Sam Supplier');
        $this->get(route('contacts.index', ['type' => 'supplier']))->assertSee('Sam Supplier')->assertDontSee('Ada Consultant');
        $this->get(route('contacts.index', ['tag' => 'strategy']))->assertSee('Ada Consultant')->assertDontSee('Sam Supplier');
        $this->get(route('contacts.index', ['role' => 'client']))->assertSee('Sam Supplier')->assertDontSee('Ada Consultant');
        $this->get(route('contacts.index', ['due' => 1]))->assertSee('Ada Consultant')->assertDontSee('Sam Supplier');
    }

    public function test_contacts_belong_to_a_workspace_and_stay_out_of_other_workspaces(): void
    {
        $contact = Contact::factory()->create(['user_id' => $this->admin->id]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->assertNotSame($this->admin->workspace_id, $other->workspace_id);
        $this->actingAs($other)->get(route('contacts.show', $contact))->assertNotFound();
        $this->get(route('contacts.index'))->assertDontSee($contact->name);
    }

    public function test_a_customer_workspace_does_not_have_the_contacts_module(): void
    {
        $customer = User::factory()->inWorkspace(Workspace::factory()->customer()->create())->create();

        $this->actingAs($customer)->get(route('contacts.index'))->assertNotFound();
    }

    public function test_a_follow_up_date_keeps_one_reminder_and_clearing_it_finishes_it(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create(['follow_up_on' => today()->addDays(3)]);

        $reminder = Reminder::where('contact_id', $contact->id)->open()->sole();
        $this->assertSame('Follow up with '.$contact->name, $reminder->title);
        $this->assertTrue($reminder->due_at->isSameDay(today()->addDays(3)));

        $contact->update(['follow_up_on' => today()->addDays(10)]);
        $this->assertTrue(Reminder::where('contact_id', $contact->id)->open()->sole()->due_at->isSameDay(today()->addDays(10)));

        $contact->update(['follow_up_on' => null]);
        $this->assertSame(0, Reminder::where('contact_id', $contact->id)->open()->count());
    }

    public function test_interactions_are_logged_and_removed(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create();

        $this->post(route('contacts.interactions.store', $contact), ['channel' => 'call', 'note' => 'Talked about the pitch.'])->assertRedirect();
        $interaction = $contact->interactions()->sole();
        $this->assertTrue($interaction->happened_on->isToday());

        $this->post(route('contacts.interactions.store', $contact), ['channel' => 'pigeon', 'note' => 'x'])->assertSessionHasErrors('channel');
        $this->post(route('contacts.interactions.store', $contact), ['channel' => 'call', 'note' => 'x', 'happened_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('happened_on');

        $elsewhere = ContactInteraction::factory()->create();
        $this->delete(route('contacts.interactions.destroy', [$contact, $elsewhere]))->assertNotFound();
        $this->delete(route('contacts.interactions.destroy', [$contact, $interaction]))->assertRedirect();
        $this->assertSame(0, $contact->interactions()->count());
    }

    public function test_a_contact_becomes_a_prospect_and_a_client_linked_to_the_same_contact(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create(['name' => 'Ada', 'company' => 'Ada Ltd', 'email' => 'ada@example.com', 'country' => 'UG']);

        $this->post(route('contacts.make-prospect', $contact))->assertRedirect();
        $prospect = Prospect::sole();
        $this->assertSame($contact->id, $prospect->contact_id);
        $this->assertSame('Ada Ltd', $prospect->name);
        $this->assertSame('ada@example.com', $prospect->contact_email);
        $this->post(route('contacts.make-prospect', $contact))->assertStatus(409);

        $this->post(route('contacts.make-client', $contact), ['rate' => 'abc'])->assertSessionHasErrors('rate');
        $this->post(route('contacts.make-client', $contact), ['rate' => '85,00'])->assertRedirect();
        $client = Client::sole();
        $this->assertSame($contact->id, $client->contact_id);
        $this->assertSame(8500, $client->rate);
        $this->assertSame(['client', 'prospect'], $contact->fresh()->roles());
    }

    public function test_converting_a_prospect_carries_its_contact_over_to_the_client(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create();
        $prospect = Prospect::factory()->create(['contact_id' => $contact->id]);

        $client = app(ProspectConverter::class)->convert($prospect, 9000);

        $this->assertSame($contact->id, $client->contact_id);
        $this->assertSame($client->id, $contact->client->id);
        $this->assertSame($contact->id, $prospect->fresh()->contact_id);
    }

    public function test_an_existing_client_or_prospect_can_be_linked_once_and_unlinked(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create();
        $client = Client::factory()->create();
        $other = Client::factory()->create();

        $this->post(route('contacts.link', $contact), ['role' => 'client', 'record_id' => $client->id])->assertRedirect();
        $this->assertSame($contact->id, $client->fresh()->contact_id);
        $this->post(route('contacts.link', $contact), ['role' => 'client', 'record_id' => $other->id])->assertStatus(409);

        $this->post(route('clients.contact', $client), ['contact_id' => ''])->assertRedirect();
        $this->assertNull($client->fresh()->contact_id);

        $prospect = Prospect::factory()->create();
        $this->post(route('prospects.contact', $prospect), ['contact_id' => $contact->id])->assertRedirect();
        $this->assertSame($contact->id, $prospect->fresh()->contact_id);
        $this->get(route('prospects.show', $prospect))->assertOk()->assertSee($contact->name);
    }

    public function test_deleting_a_contact_unlinks_the_client_and_prospect_and_keeps_them(): void
    {
        $this->actingAs($this->admin);
        $contact = Contact::factory()->create(['follow_up_on' => today()->addDay()]);
        $client = Client::factory()->create(['contact_id' => $contact->id]);
        $prospect = Prospect::factory()->create(['contact_id' => $contact->id]);

        $this->delete(route('contacts.destroy', $contact))->assertRedirect(route('contacts.index'));

        $this->assertNull($client->fresh()->contact_id);
        $this->assertNull($prospect->fresh()->contact_id);
        $this->assertSame(0, Reminder::where('contact_id', $contact->id)->count());
    }

    public function test_the_backfill_links_by_email_creates_missing_contacts_and_is_idempotent(): void
    {
        $this->actingAs($this->admin);
        $existing = Contact::factory()->create(['email' => 'known@example.com']);
        $client = Client::factory()->create(['email' => 'KNOWN@example.com']);
        $prospect = Prospect::factory()->create(['contact_name' => 'Pat', 'contact_email' => 'pat@example.com']);
        $noEmail = Client::factory()->create(['email' => null]);

        $first = app(ContactRoles::class)->backfill();

        $this->assertSame($existing->id, $client->fresh()->contact_id);
        $this->assertSame('Pat', $prospect->fresh()->contact->name);
        $this->assertSame(2, $first['linked']);
        $this->assertSame(1, $first['created']);
        $this->assertCount(1, $first['without_email']);
        $this->assertNull($noEmail->fresh()->contact_id);

        $second = app(ContactRoles::class)->backfill();
        $this->assertSame(0, $second['linked']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(2, Contact::count());

        $this->artisan('contacts:backfill')->assertSuccessful();
    }

    public function test_the_tools_add_list_update_log_and_convert_a_contact(): void
    {
        Sanctum::actingAs($this->admin);

        $added = $this->callTool('add-contact-tool', ['name' => 'Confidence Diviport', 'type' => 'consultant', 'email' => 'melody@example.com', 'tags' => ['consulting']]);
        $this->assertFalse($added['error']);
        $id = $added['data']['id'];
        $this->assertSame(['consulting'], $added['data']['tags']);
        $this->assertTrue($this->callTool('add-contact-tool', ['name' => 'Again', 'email' => 'melody@example.com'])['error']);

        $this->assertCount(1, $this->callTool('list-contacts-tool', ['query' => 'confidence'])['data']['contacts']);
        $this->assertCount(0, $this->callTool('list-contacts-tool', ['role' => 'client'])['data']['contacts']);

        $updated = $this->callTool('update-contact-tool', ['id' => $id, 'follow_up_on' => today()->addDays(5)->toDateString(), 'notes' => 'Not needed yet.']);
        $this->assertFalse($updated['error']);
        $this->assertSame('Confidence Diviport', $updated['data']['name']);
        $this->assertSame(1, Reminder::where('contact_id', $id)->open()->count());

        $this->assertFalse($this->callTool('log-contact-interaction-tool', ['contact_id' => $id, 'channel' => 'linkedin', 'note' => 'Said not yet.'])['error']);
        $this->assertTrue($this->callTool('log-contact-interaction-tool', ['contact_id' => $id, 'channel' => 'pigeon', 'note' => 'x'])['error']);
        $this->assertCount(1, $this->callTool('get-contact-tool', ['id' => $id])['data']['interactions']);

        $this->assertTrue($this->callTool('convert-contact-tool', ['id' => $id, 'to' => 'client'])['error']);
        $this->assertFalse($this->callTool('convert-contact-tool', ['id' => $id, 'to' => 'client', 'rate' => '150,00'])['error']);
        $this->assertTrue($this->callTool('convert-contact-tool', ['id' => $id, 'to' => 'client', 'rate' => '150,00'])['error']);
        $this->assertSame(['client'], $this->callTool('get-contact-tool', ['id' => $id])['data']['roles']);
    }

    public function test_files_are_filed_under_a_contact_and_stay_out_of_assets(): void
    {
        Storage::fake('local');
        $contact = Contact::factory()->create(['user_id' => $this->admin->id, 'name' => 'Babel Audio']);

        $this->actingAs($this->admin)->post(route('contacts.files.store', $contact), [
            'file' => UploadedFile::fake()->create('Agreement.pdf', 200, 'application/pdf'),
            'title' => 'Signed agreement',
        ])->assertRedirect(route('contacts.show', $contact));

        $upload = Upload::sole();
        $this->assertSame($contact->id, $upload->contact_id);
        Storage::disk('local')->assertExists($upload->path);
        $this->get(route('contacts.show', $contact))->assertOk()->assertSee('Signed agreement');
        $this->get(route('library.index'))->assertOk()->assertDontSee('Signed agreement');
        $this->get(route('library.download', $upload))->assertOk();

        $other = Contact::factory()->create(['user_id' => $this->admin->id]);
        $this->delete(route('contacts.files.destroy', [$other, $upload]))->assertNotFound();
        $this->delete(route('contacts.files.destroy', [$contact, $upload]))->assertRedirect(route('contacts.show', $contact));
        $this->assertDatabaseCount('uploads', 0);
        Storage::disk('local')->assertMissing($upload->path);
    }

    public function test_deleting_a_contact_moves_its_files_to_assets(): void
    {
        $contact = Contact::factory()->create(['user_id' => $this->admin->id]);
        $upload = Upload::factory()->create(['user_id' => $this->admin->id, 'contact_id' => $contact->id, 'title' => 'Kept file']);

        $this->actingAs($this->admin)->delete(route('contacts.destroy', $contact))->assertRedirect(route('contacts.index'));

        $this->assertNull($upload->fresh()->contact_id);
        $this->get(route('library.index'))->assertSee('Kept file');
    }

    public function test_the_update_upload_tool_files_an_upload_under_a_contact_and_back(): void
    {
        Sanctum::actingAs($this->admin);
        $contact = Contact::factory()->create(['user_id' => $this->admin->id]);
        $upload = Upload::factory()->create(['user_id' => $this->admin->id]);

        $this->assertTrue($this->callTool('update-upload-tool', ['id' => $upload->id, 'contact_id' => $contact->id + 99])['error']);
        $this->assertFalse($this->callTool('update-upload-tool', ['id' => $upload->id, 'contact_id' => $contact->id])['error']);
        $this->assertSame($contact->id, $upload->fresh()->contact_id);
        $this->assertSame([], $this->callTool('list-uploads-tool')['data']['uploads']);

        $this->callTool('update-upload-tool', ['id' => $upload->id, 'contact_id' => 0]);
        $this->assertNull($upload->fresh()->contact_id);
    }
}
