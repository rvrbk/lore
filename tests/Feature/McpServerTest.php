<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\JournalEntry;
use App\Models\Page;
use App\Models\Reminder;
use App\Models\Space;
use App\Models\Task;
use App\Models\TaxDocument;
use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['email' => 'me@example.com']);
        Sanctum::actingAs($this->user);
    }

    /**
     * Call a tool through the HTTP endpoint and return the decoded JSON it answered with.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function callTool(string $tool, array $arguments = []): array
    {
        $response = $this->postJson('/mcp/lore', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ])->assertOk();

        $result = $response->json('result');
        $text = $result['content'][0]['text'] ?? '';

        return ['error' => (bool) ($result['isError'] ?? false) || $response->json('error') !== null, 'text' => $text, 'data' => json_decode($text, true) ?? [], 'raw' => $response->json()];
    }

    public function test_the_endpoint_needs_a_token(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    }

    public function test_pages_can_be_created_updated_listed_and_deleted(): void
    {
        $space = Space::create(['name' => 'Ops']);

        $created = $this->callTool('create-page-tool', ['space' => 'ops', 'title' => 'Runbook', 'body' => 'Step one', 'tags' => ['Ops']])['data'];
        $this->assertSame(['ops'], $created['tags']);
        $page = Page::findOrFail($created['id']);
        $this->assertSame(1, $page->revisions()->count());

        $child = $this->callTool('create-page-tool', ['space' => 'ops', 'title' => 'Child', 'parent_id' => $page->id])['data'];
        $this->callTool('update-page-tool', ['id' => $page->id, 'body' => 'Step two', 'parent_id' => $child['id']]);
        $this->assertSame('Step one', $page->refresh()->body, 'a page cannot move under its own child');

        $this->callTool('update-page-tool', ['id' => $page->id, 'body' => 'Step two']);
        $this->assertSame('Step two', $page->refresh()->body);
        $this->assertSame(2, $page->revisions()->count());
        $this->assertSame(['ops'], $page->tags->pluck('name')->all(), 'tags are kept when not passed');

        $this->assertSame(['Runbook'], array_column($this->callTool('list-pages-tool', ['query' => 'two'])['data']['pages'], 'title'));
        $this->assertSame('Step two', $this->callTool('get-page-tool', ['id' => $page->id])['data']['body']);

        $this->callTool('delete-page-tool', ['id' => $page->id]);
        $this->assertModelMissing($page);
        $this->assertSame($space->id, Page::find($child['id'])->space_id);
        $this->assertTrue($this->callTool('get-page-tool', ['id' => $page->id])['error']);
    }

    public function test_tasks_move_between_columns_and_complete_their_reminder(): void
    {
        $a = $this->callTool('create-task-tool', ['title' => 'A', 'remind_at' => now()->addDay()->toIso8601String(), 'tags' => ['work']])['data'];
        $b = $this->callTool('create-task-tool', ['title' => 'B'])['data'];
        $this->assertSame([1, 2], [$a['position'], $b['position']]);
        $this->assertNotNull($a['remind_at']);

        $this->callTool('update-task-tool', ['id' => $b['id'], 'position' => 0]);
        $this->assertSame(['B', 'A'], array_column($this->callTool('list-tasks-tool', ['status' => 'todo'])['data']['tasks'], 'title'));

        $done = $this->callTool('update-task-tool', ['id' => $a['id'], 'status' => 'done', 'priority' => 'high'])['data'];
        $this->assertSame(['done', 'high'], [$done['status'], $done['priority']]);
        $this->assertNull($done['remind_at']);
        $this->assertSame(1, Reminder::whereNotNull('completed_at')->count());
        $this->assertSame(['work'], $done['tags']);

        $this->assertTrue($this->callTool('create-task-tool', ['title' => 'X', 'status' => 'nope'])['error']);

        $this->callTool('delete-task-tool', ['id' => $b['id']]);
        $this->assertSame(1, Task::count());
    }

    public function test_hashtags_passed_to_page_and_reminder_tools_become_tags(): void
    {
        Space::create(['name' => 'Ops', 'slug' => 'ops']);
        $due = now()->addDay()->startOfHour()->toIso8601String();

        $page = Page::findOrFail($this->callTool('create-page-tool', ['space' => 'ops', 'title' => 'Runbook #infra', 'body' => 'Restart #server', 'tags' => ['ops']])['data']['id']);
        $this->assertSame(['Runbook', 'Restart'], [$page->title, $page->body]);
        $this->assertSame('infra, ops, server', $page->tagList());

        $this->callTool('update-page-tool', ['id' => $page->id, 'body' => 'Restart #on-call']);
        $this->assertSame('Restart', $page->refresh()->body);
        $this->assertSame('infra, on-call, ops, server', $page->tagList());

        $reminder = Reminder::findOrFail($this->callTool('create-reminder-tool', ['title' => 'Call Ada #kampala', 'due_at' => $due, 'notes' => 'Ask #invoice'])['data']['id']);
        $this->assertSame(['Call Ada', 'Ask'], [$reminder->title, $reminder->notes]);
        $this->assertSame('invoice, kampala', $reminder->tagList());

        $this->callTool('update-reminder-tool', ['id' => $reminder->id, 'title' => 'Call Ada back #urgent']);
        $this->assertSame('Call Ada back', $reminder->refresh()->title);
        $this->assertSame('invoice, kampala, urgent', $reminder->tagList());
    }

    public function test_reminders_can_be_created_rescheduled_completed_and_deleted(): void
    {
        $due = now()->addDay()->startOfHour();
        $made = $this->callTool('create-reminder-tool', ['title' => 'Call Ada', 'due_at' => $due->toIso8601String(), 'recurrence' => 'weekly'])['data'];
        $reminder = Reminder::findOrFail($made['id']);
        $this->assertSame($this->user->id, $reminder->user_id);

        $this->assertTrue($this->callTool('create-reminder-tool', ['title' => 'Bad', 'due_at' => $due->toIso8601String(), 'recurrence' => 'hourly'])['error']);

        $reminder->update(['notified_at' => now()]);
        $this->callTool('update-reminder-tool', ['id' => $reminder->id, 'title' => 'Call Ada back', 'due_at' => $due->copy()->addHours(2)->toIso8601String()]);
        $this->assertSame('Call Ada back', $reminder->refresh()->title);
        $this->assertNull($reminder->notified_at);

        $this->callTool('update-reminder-tool', ['id' => $reminder->id, 'completed' => true]);
        $this->assertNull($reminder->refresh()->completed_at, 'a recurring reminder rolls forward instead');
        $this->assertTrue($reminder->due_at->isAfter($due->copy()->addDays(6)));

        $once = $this->callTool('create-reminder-tool', ['title' => 'Once', 'due_at' => $due->toIso8601String()])['data'];
        $this->callTool('update-reminder-tool', ['id' => $once['id'], 'completed' => true]);
        $this->assertSame(['Call Ada back'], array_column($this->callTool('list-reminders-tool')['data']['reminders'], 'title'));
        $this->assertCount(2, $this->callTool('list-reminders-tool', ['include_completed' => true])['data']['reminders']);
        $this->callTool('update-reminder-tool', ['id' => $once['id'], 'completed' => false]);
        $this->assertNull(Reminder::find($once['id'])->completed_at);

        $this->callTool('delete-reminder-tool', ['id' => $once['id']]);
        $this->assertNull(Reminder::find($once['id']));
    }

    public function test_reminders_of_other_users_are_invisible(): void
    {
        $theirs = Reminder::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->assertTrue($this->callTool('get-reminder-tool', ['id' => $theirs->id])['error']);
        $this->assertTrue($this->callTool('update-reminder-tool', ['id' => $theirs->id, 'title' => 'Mine now'])['error']);
        $this->assertTrue($this->callTool('delete-reminder-tool', ['id' => $theirs->id])['error']);
        $this->assertSame([], $this->callTool('list-reminders-tool')['data']['reminders']);
        $this->assertModelExists($theirs);
    }

    public function test_tokens_are_made_and_revoked_on_the_settings_page_after_confirming_the_password(): void
    {
        $this->get(route('settings.mcp'))->assertOk()->assertSee(route('mcp.lore'))->assertSee('&lt;your token&gt;', false);

        $this->post(route('settings.mcp.store'), ['name' => 'Laptop'])->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);

        $this->post(route('settings.mcp.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('settings.mcp.store'), ['name' => 'Laptop'])->assertRedirect(route('settings.mcp'))->assertSessionHas('new_token');
        $page = $this->get(route('settings.mcp'))->assertSee('Laptop')->assertSee('never used')->assertSee('VS Code (GitHub Copilot)')->assertSee('Copilot CLI')->assertSee('Cursor')->assertSee('Codex');
        $this->assertStringNotContainsString('&lt;your token&gt;', $page->getContent(), 'a created token is filled into the snippets');

        $token = $this->user->tokens()->firstOrFail();
        $stranger = User::factory()->create()->createToken('theirs')->accessToken;
        $this->delete(route('settings.mcp.destroy', $stranger->id))->assertNotFound();
        $this->delete(route('settings.mcp.destroy', $token->id))->assertRedirect(route('settings.mcp'));
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertSame(1, $stranger->newQuery()->count());
    }

    /** @return array<string, mixed> */
    private function bookExpense(): array
    {
        $this->asAdmin();

        return $this->callTool('create-expense-tool', [
            'date' => '2026-12-01', 'description' => 'Hosting', 'counterparty' => 'Host Example', 'country' => 'DE',
            'treatment' => 'purchase_eu', 'amount' => '12,00', 'category' => '4000', 'paid' => 'bank',
        ]);
    }

    public function test_an_expense_shows_up_in_the_return_and_a_reversal_takes_it_out(): void
    {
        $this->travelTo('2026-12-03');
        $entry = $this->bookExpense()['data'];

        $before = $this->callTool('get-vat-return-tool', ['year' => 2026, 'quarter' => 4])['data'];
        $this->callTool('reverse-entry-tool', ['id' => $entry['id']]);
        $after = $this->callTool('get-vat-return-tool', ['year' => 2026, 'quarter' => 4])['data'];

        $this->assertSame(['base' => 12, 'tax' => 2], $before['boxes']['4b']);
        $this->assertSame(3, $before['boxes']['5b']['tax']);
        $this->assertSame(['base' => 0, 'tax' => 0], $after['boxes']['4b']);
        $this->assertSame('2026-0001', $this->callTool('get-entry-tool', ['id' => $entry['id']])['data']['reference']);
        $this->assertCount(0, $this->callTool('list-entries-tool', ['year' => 2026])['data']['entries']);
        $this->assertCount(2, $this->callTool('list-entries-tool', ['year' => 2026, 'include_reversed' => true])['data']['entries']);
    }

    public function test_income_and_journal_entries_can_be_booked_and_reported(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03');
        $this->callTool('create-journal-entry-tool', ['date' => '2026-11-25', 'description' => 'Opening balance', 'lines' => [
            ['account' => '1000', 'debit' => '500'], ['account' => '0500', 'credit' => '500'],
        ]]);
        $this->callTool('create-income-tool', [
            'date' => '2026-12-01', 'description' => 'Advice', 'counterparty' => 'Client', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => '1.000,00', 'category' => '8000', 'paid' => 'unpaid',
        ]);

        $report = $this->callTool('get-year-report-tool', ['year' => 2026])['data'];

        $this->assertSame('1.000,00', $report['profit']);
        $this->assertContains('1000', array_column($this->callTool('list-accounts-tool')['data']['accounts'], 'code'));
    }

    public function test_bookkeeping_refuses_unclear_amounts_and_filed_quarters(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03');
        $this->assertTrue($this->callTool('create-journal-entry-tool', ['date' => '2026-12-01', 'description' => 'x', 'lines' => [
            ['account' => '1000', 'debit' => '1.500'], ['account' => '0500', 'credit' => '1.500'],
        ]])['error']);
        TaxPeriod::factory()->create(['user_id' => $this->user->id, 'filed_at' => now()]);

        $this->assertTrue($this->bookExpense()['error']);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_another_users_entry_cannot_be_read_or_reversed(): void
    {
        $this->asAdmin();
        $theirs = JournalEntry::factory()->create(['user_id' => User::factory()]);

        $this->assertTrue($this->callTool('get-entry-tool', ['id' => $theirs->id])['error']);
        $this->assertTrue($this->callTool('reverse-entry-tool', ['id' => $theirs->id])['error']);
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_bookkeeping_offers_no_way_to_delete_outright_or_file(): void
    {
        $this->asAdmin();
        $tools = collect($this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['per_page' => 100]])->json('result.tools'))->pluck('name');
        $names = $tools->filter(fn (string $name) => preg_match('/account|entry|entries|income|expense|vat|year/', $name) === 1);

        $this->assertSame([], $names->filter(fn (string $name) => preg_match('/delete|file|attach/', $name) === 1)->values()->all());
    }

    public function test_every_tool_is_listed_without_paging(): void
    {
        $this->asAdmin();
        $result = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result');

        $this->assertContains('get-year-report-tool', array_column($result['tools'], 'name'));
        $this->assertArrayNotHasKey('nextCursor', $result);
    }

    private function asAdmin(): void
    {
        $this->user->forceFill(['role' => User::ROLE_ADMIN])->save();
    }

    public function test_every_tool_has_a_title_and_says_whether_it_only_reads(): void
    {
        $this->user->forceFill(['role' => User::ROLE_ADMIN])->save();

        $tools = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools');

        $unlabelled = array_filter($tools, fn (array $tool): bool => ($tool['title'] ?? '') === ''
            || ($tool['annotations']['readOnlyHint'] ?? false) === ($tool['annotations']['destructiveHint'] ?? false));
        $this->assertSame([], array_column($unlabelled, 'name'));
        $this->assertCount(89, $tools);
    }

    public function test_calendar_feeds_can_be_added_listed_and_deleted(): void
    {
        Http::fake(['good.example.com/*' => Http::response("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"), '*' => Http::response('nope', 404)]);

        $good = $this->callTool('add-calendar-feed-tool', ['name' => 'Laravel NL', 'url' => 'webcal://good.example.com/laravel.ics', 'color' => '#f97316'])['data'];
        $this->assertTrue($good['loaded']);
        $this->assertSame('#f97316', $good['color']);

        $broken = $this->callTool('add-calendar-feed-tool', ['name' => 'Broken', 'url' => 'https://bad.example.com/x.ics'])['data'];
        $this->assertFalse($broken['loaded']);
        $this->assertSame('#818cf8', $broken['color']);

        $this->assertTrue($this->callTool('add-calendar-feed-tool', ['name' => 'Nope', 'url' => 'ftp://example.com/x.ics'])['error']);
        $this->assertSame(['Broken', 'Laravel NL'], array_column($this->callTool('list-calendar-feeds-tool')['data']['feeds'], 'name'));

        $this->callTool('delete-calendar-feed-tool', ['id' => $good['id']]);
        $this->assertSame(['Broken'], array_column($this->callTool('list-calendar-feeds-tool')['data']['feeds'], 'name'));
        $this->assertTrue($this->callTool('delete-calendar-feed-tool', ['id' => $good['id']])['error']);
    }

    public function test_bookkeeping_tools_are_for_admins_only(): void
    {
        $listed = array_column($this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');

        $this->assertContains('list-pages-tool', $listed);
        $this->assertSame([], preg_grep('/account|entry|entries|income|expense|vat|year|receipt|report|invoice/', $listed));
        // A tool that is not registered does not exist: the call is refused.
        foreach (['list-accounts-tool', 'create-expense-tool', 'get-year-report-tool'] as $tool) {
            $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => ['year' => 2026]]])
                ->assertJsonPath('error.message', "Tool [{$tool}] not found.");
        }

        $this->assertSame(0, JournalEntry::count());
    }

    /** @return array<string, mixed> */
    private function bookUnpaid(array $data = []): array
    {
        return $this->callTool('create-expense-tool', $data + [
            'date' => '2026-12-01', 'description' => 'Hosting', 'counterparty' => 'Host Example', 'country' => 'NL', 'invoice_number' => 'H-1',
            'treatment' => 'purchase_none', 'amount' => '12,00', 'category' => '4000', 'paid' => 'unpaid',
        ]);
    }

    private function uploadLink(int $entryId): string
    {
        return $this->callTool('attach-receipt-tool', ['id' => $entryId])['data']['upload_url'];
    }

    public function test_a_receipt_is_sent_to_a_single_use_link(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $entry = $this->bookUnpaid()['data'];
        $link = $this->uploadLink($entry['id']);
        $this->app['auth']->forgetGuards();

        $this->post($link, ['file' => UploadedFile::fake()->createWithContent('bill.pdf', 'receipt-body')])->assertOk()->assertJsonPath('entry', '2026-0001');
        $this->post($link, ['file' => UploadedFile::fake()->createWithContent('other.pdf', 'something-else')])->assertStatus(410);

        $this->assertSame(['bill.pdf'], Attachment::pluck('original_name')->all());
        $this->assertSame('receipt-body', Storage::disk('receipts')->get(Attachment::sole()->path));
    }

    public function test_the_same_file_is_not_attached_twice(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $entry = $this->bookUnpaid()['data'];

        foreach (range(1, 2) as $attempt) {
            $this->post($this->uploadLink($entry['id']), ['file' => UploadedFile::fake()->createWithContent('bill.pdf', 'receipt-body')])->assertOk();
        }

        $this->assertDatabaseCount('journal_attachments', 1);
    }

    public function test_an_upload_link_cannot_be_altered_outlived_or_used_for_other_files(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $first = $this->bookUnpaid()['data'];
        $second = $this->bookUnpaid(['invoice_number' => 'H-2'])['data'];
        $link = $this->uploadLink($first['id']);
        $file = fn (string $name = 'bill.pdf') => ['file' => UploadedFile::fake()->create($name, 1)];

        $this->post(str_replace("/{$first['id']}?", "/{$second['id']}?", $link), $file())->assertForbidden();
        $this->post($link, $file('page.html'))->assertStatus(422);
        $this->post($link, [])->assertStatus(422);
        $this->travel(11)->minutes();
        $this->post($link, $file())->assertForbidden();
        $this->assertDatabaseCount('journal_attachments', 0);
    }

    public function test_a_link_stops_working_when_its_owner_is_no_longer_an_admin(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $link = $this->uploadLink($this->bookUnpaid()['data']['id']);
        $this->user->forceFill(['role' => User::ROLE_USER])->save();

        $this->post($link, ['file' => UploadedFile::fake()->create('bill.pdf', 1)])->assertForbidden();
    }

    public function test_a_tax_document_is_sent_to_a_single_use_link_and_listed(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $link = $this->callTool('add-tax-document-tool', ['kind' => 'btw', 'year' => 2026, 'quarter' => 4])['data']['upload_url'];
        $this->app['auth']->forgetGuards();

        $this->post($link, ['file' => UploadedFile::fake()->createWithContent('aangifte.pdf', 'filed')])->assertOk()->assertJsonPath('quarter', 4);
        $this->post($link, ['file' => UploadedFile::fake()->createWithContent('again.pdf', 'other')])->assertStatus(410);

        $document = TaxDocument::sole();
        $this->assertSame(['btw', 2026, 4, 'aangifte.pdf'], [$document->kind, $document->year, $document->quarter, $document->original_name]);
        $this->assertSame('filed', Storage::disk('receipts')->get($document->path));

        Sanctum::actingAs($this->user);
        $listed = $this->callTool('list-tax-documents-tool', ['year' => 2026])['data']['documents'];
        $this->assertSame(['aangifte.pdf'], array_column($listed, 'filename'));
        $this->assertSame([], $this->callTool('list-tax-documents-tool', ['year' => 2025])['data']['documents']);
    }

    public function test_a_tax_document_link_keeps_to_its_period_and_owner_and_refuses_other_files(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $link = $this->callTool('add-tax-document-tool', ['kind' => 'btw', 'year' => 2026, 'quarter' => 4])['data']['upload_url'];
        $this->app['auth']->forgetGuards();
        $file = fn (string $name = 'aangifte.pdf') => ['file' => UploadedFile::fake()->create($name, 1)];

        $this->post(str_replace('quarter=4', 'quarter=3', $link), $file())->assertForbidden();
        $this->post($link, $file('page.html'))->assertStatus(422);
        $this->post($link, [])->assertStatus(422);
        $this->travel(11)->minutes();
        $this->post($link, $file())->assertForbidden();
        $this->assertSame(0, TaxDocument::count());
    }

    public function test_a_tax_document_link_is_only_made_for_a_valid_period_and_admins(): void
    {
        $this->assertSame([], preg_grep('/tax-document/', array_column($this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name')));

        $this->asAdmin();
        $this->assertTrue($this->callTool('add-tax-document-tool', ['kind' => 'income_tax', 'year' => 2026, 'quarter' => 2])['error']);
        $this->assertTrue($this->callTool('add-tax-document-tool', ['kind' => 'btw', 'year' => 2026, 'quarter' => 0])['error']);
        $this->assertFalse($this->callTool('add-tax-document-tool', ['kind' => 'income_tax', 'year' => 2026, 'quarter' => 0])['error']);
    }

    public function test_no_link_is_given_for_another_users_entry(): void
    {
        $this->asAdmin();
        $theirs = JournalEntry::factory()->create(['user_id' => User::factory()]);

        $this->assertTrue($this->callTool('attach-receipt-tool', ['id' => $theirs->id])['error']);
        $this->assertTrue($this->callTool('settle-entry-tool', ['id' => $theirs->id, 'date' => '2026-12-02', 'paid' => 'bank'])['error']);
    }

    public function test_an_unpaid_entry_is_marked_as_paid_once(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $entry = $this->bookUnpaid()['data'];
        $arguments = ['id' => $entry['id'], 'date' => '2026-12-02', 'paid' => 'private'];

        $this->assertSame($entry['id'], $this->callTool('settle-entry-tool', $arguments)['data']['settles_id']);
        $this->assertTrue($this->callTool('settle-entry-tool', $arguments)['error']);
    }

    public function test_the_same_supplier_invoice_is_booked_once_until_reversed(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $entry = $this->bookUnpaid()['data'];

        $this->assertTrue($this->bookUnpaid(['counterparty' => 'host example'])['error']);
        $this->assertFalse($this->bookUnpaid(['counterparty' => 'Another Host'])['error']);
        $this->callTool('reverse-entry-tool', ['id' => $entry['id']]);
        $this->assertFalse($this->bookUnpaid()['error']);
    }

    public function test_a_repeated_request_key_books_once(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $journal = ['date' => '2026-12-01', 'description' => 'Deposit', 'request_key' => 'deposit-1', 'lines' => [
            ['account' => '1000', 'debit' => '5'], ['account' => '0500', 'credit' => '5'],
        ]];
        $expense = ['invoice_number' => null, 'request_key' => 'bill-1'];

        $this->assertSame($this->callTool('create-journal-entry-tool', $journal)['data']['id'], $this->callTool('create-journal-entry-tool', $journal)['data']['id']);
        $this->assertSame($this->bookUnpaid($expense)['data']['id'], $this->bookUnpaid($expense)['data']['id']);
        $this->assertSame(2, JournalEntry::count());
    }

    public function test_an_entry_is_updated_by_replacing_it_and_btw_follows_the_new_amount(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $entry = $this->bookUnpaid(['treatment' => 'purchase_nl', 'amount' => '100'])['data'];

        $new = $this->callTool('update-entry-tool', ['id' => $entry['id'], 'amount' => '200', 'description' => 'More hosting'])['data'];

        $this->assertSame(['200,00', '42,00', '0,00'], array_column($new['lines'], 'debit'));
        $this->assertSame(['More hosting', 'H-1'], [$new['description'], $new['invoice_number']]);
        $this->assertSame([$new['id']], array_column($this->callTool('list-entries-tool')['data']['entries'], 'id'));
        $this->assertTrue($this->callTool('update-entry-tool', ['id' => $entry['id'], 'amount' => '1'])['error']);
    }

    public function test_a_journal_entry_can_be_updated(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');
        $lines = fn (string $amount) => [['account' => '1000', 'debit' => $amount], ['account' => '0500', 'credit' => $amount]];
        $entry = $this->callTool('create-journal-entry-tool', ['date' => '2026-11-25', 'description' => 'Opening', 'lines' => $lines('5')])['data'];

        $new = $this->callTool('update-entry-tool', ['id' => $entry['id'], 'lines' => $lines('7')])['data'];

        $this->assertSame(['7,00', '0,00'], array_column($new['lines'], 'debit'));
    }

    public function test_accounts_can_be_added_and_renamed(): void
    {
        $this->asAdmin();

        $this->assertFalse($this->callTool('add-account-tool', ['code' => '4400', 'name' => 'Phone', 'type' => 'expense'])['error']);
        $this->assertTrue($this->callTool('add-account-tool', ['code' => '4400', 'name' => 'Again', 'type' => 'expense'])['error']);
        $this->assertFalse($this->callTool('rename-account-tool', ['code' => '4400', 'name' => 'Telephone'])['error']);
        $this->assertTrue($this->callTool('rename-account-tool', ['code' => '9999', 'name' => 'x'])['error']);

        $this->assertDatabaseHas('ledger_accounts', ['code' => '4400', 'name' => 'Telephone', 'type' => 'expense']);
    }

    public function test_a_report_pdf_is_fetched_from_a_single_use_link(): void
    {
        $this->asAdmin();
        $this->travelTo('2026-12-03 12:00');

        foreach (['btw-2026-Q4.pdf' => ['report' => 'btw', 'year' => 2026, 'quarter' => 4], 'year-2026.pdf' => ['report' => 'year', 'year' => 2026]] as $name => $arguments) {
            $link = $this->callTool('report-pdf-tool', $arguments)['data']['download_url'];
            $this->app['auth']->forgetGuards();

            $this->get($link)->assertOk()->assertDownload($name);
            $this->get($link)->assertStatus(410);
            $this->get($link.'x')->assertForbidden();
            Sanctum::actingAs($this->user);
        }

        $this->assertTrue($this->callTool('report-pdf-tool', ['report' => 'btw', 'year' => 2020, 'quarter' => 1])['error']);
    }

    public function test_an_invoice_is_drafted_issued_and_downloaded(): void
    {
        Storage::fake('receipts');
        $this->asAdmin();
        $this->travelTo('2026-12-07 12:00');
        $this->callTool('update-company-tool', [
            'trade_name' => 'Acme', 'street' => 'Dorpsstraat 1', 'postal_code' => '1234 AB', 'city' => 'Utrecht',
            'kvk_number' => '12345678', 'btw_id' => 'NL123456789B01', 'iban' => 'NL91ABNA0417164300',
        ]);
        $this->callTool('add-client-tool', ['name' => 'Client Co', 'rate' => '80,00', 'street' => 'Weg 2', 'city' => 'Ede', 'country' => 'NL']);

        $draft = $this->callTool('create-invoice-tool', ['client' => 'Client Co', 'treatment' => 'sale_nl_21', 'lines' => [['description' => 'Build', 'unit_price' => '100,00']]])['data'];
        $changed = $this->callTool('update-invoice-tool', ['id' => $draft['id'], 'brand' => 'job-scout'])['data'];
        $issued = $this->callTool('issue-invoice-tool', ['id' => $draft['id']])['data'];

        $this->assertSame([], $draft['missing']);
        $this->assertSame(['job-scout', '121,00'], [$changed['brand'], $changed['total']]);
        $this->assertSame('2026-001', $issued['number']);
        $this->assertTrue($this->callTool('update-invoice-tool', ['id' => $draft['id'], 'notes' => 'Late'])['error']);

        $link = $this->callTool('invoice-pdf-tool', ['id' => $draft['id'], 'brand' => 'lore'])['data']['download_url'];
        $this->app['auth']->forgetGuards();

        $this->get($link)->assertOk()->assertDownload('invoice-2026-001.pdf');
        $this->get($link)->assertStatus(410);
    }

    public function test_add_site_tool_monitors_the_site_and_rejects_duplicates(): void
    {
        $this->user->forceFill(['role' => User::ROLE_ADMIN])->save();
        Http::fake(['https://flowline.example*' => Http::response('ok', 200)]);

        $added = $this->callTool('add-site-tool', ['name' => 'Flowline', 'url' => 'https://flowline.example', 'property_id' => '123456789'])['data'];

        $this->assertTrue($added['is_up']);
        $this->assertTrue($added['in_analytics']);
        $this->assertCount(1, array_filter($added['still_missing'], fn (string $line) => str_contains($line, 'No server folder')));
        $this->assertDatabaseHas('monitors', ['name' => 'Flowline', 'url' => 'https://flowline.example', 'show_in_search' => true]);
        $this->assertDatabaseHas('analytics_sites', ['name' => 'Flowline', 'property_id' => '123456789']);

        $this->assertTrue($this->callTool('add-site-tool', ['name' => 'Flowline', 'url' => 'https://other.example'])['error']);
        $this->assertTrue($this->callTool('add-site-tool', ['name' => 'Other', 'url' => 'https://flowline.example'])['error']);
        $this->assertTrue($this->callTool('add-site-tool', ['name' => 'Bad', 'url' => 'https://bad.example', 'deploy_path' => '/etc'])['error']);
    }
}
