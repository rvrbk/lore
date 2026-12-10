<?php

namespace Tests\Feature;

use App\Mcp\Servers\LoreServer;
use App\Mcp\Tools\CreateReminderTool;
use App\Mcp\Tools\ListRemindersTool;
use App\Mcp\Tools\UpdateReminderTool;
use App\Models\Reminder;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::factory()->create());
    }

    public function test_saving_a_reminder_stores_typed_tags_and_hashtags(): void
    {
        $this->post(route('reminders.store'), ['title' => 'Call venue #kampala', 'due_at' => '2026-12-14 10:00', 'recurrence' => 'none', 'tags' => 'Networking'])->assertSessionHasNoErrors();

        $this->assertSame(['kampala', 'networking'], Reminder::firstOrFail()->tags->pluck('name')->all());
    }

    public function test_updating_without_a_tags_field_keeps_the_tags(): void
    {
        $reminder = $this->reminder('Renew domain', ['domains']);

        $this->put(route('reminders.update', $reminder), ['title' => 'Renew domain', 'due_at' => '2026-12-14 10:00', 'recurrence' => 'none']);

        $this->assertSame(['domains'], $reminder->tags()->pluck('name')->all());
    }

    public function test_the_list_filters_on_text_and_tag_together(): void
    {
        $this->reminder('Ask Hive Colab', ['kampala']);
        $this->reminder('Hive off the invoices', ['btw']);
        $this->reminder('Contact co-organizer', ['kampala']);

        $this->get(route('reminders.index', ['q' => 'hive', 'tag' => 'kampala']))
            ->assertSee('Ask Hive Colab')
            ->assertDontSee('Hive off the invoices')
            ->assertDontSee('Contact co-organizer');
    }

    public function test_a_search_reaches_notes_and_older_completed_reminders(): void
    {
        $this->reminder('Old one', [], ['notes' => 'about the zebra', 'completed_at' => now()->subYear()]);
        Reminder::factory()->count(20)->create(['completed_at' => now()]);

        $this->get(route('reminders.index'))->assertDontSee('Old one');
        $this->get(route('reminders.index', ['q' => 'zebra']))->assertSee('Old one');
    }

    public function test_tags_used_only_by_reminders_survive_cleanup_by_others(): void
    {
        $this->reminder('Mine', ['mine-only']);
        $this->actingAs(User::factory()->create());

        Task::createAtBottom(['title' => 'Unrelated'])->syncTagNames('other');

        $this->assertTrue(Tag::where('name', 'mine-only')->exists());
    }

    public function test_tag_page_and_site_search_include_reminders(): void
    {
        $this->reminder('Ask Hive Colab', ['kampala']);

        $this->get(route('tags.show', 'kampala'))->assertSee('Ask Hive Colab');
        $this->get(route('tags.index'))->assertSee('1r');
    }

    public function test_mcp_creates_updates_and_lists_by_tag_and_text(): void
    {
        $server = LoreServer::actingAs($this->user);
        $server->tool(CreateReminderTool::class, ['title' => 'Ask Hive Colab', 'due_at' => '2026-12-14T10:00:00+01:00', 'tags' => ['kampala']])->assertOk()->assertSee('kampala');
        $other = $this->reminder('File BTW');

        $server->tool(UpdateReminderTool::class, ['id' => $other->id, 'tags' => ['btw']])->assertOk();

        $server->tool(ListRemindersTool::class, ['tag' => 'btw'])->assertSee('File BTW')->assertDontSee('Ask Hive Colab');
        $server->tool(ListRemindersTool::class, ['query' => 'hive'])->assertSee('Ask Hive Colab')->assertDontSee('File BTW');
    }

    /**
     * @param  array<int, string>  $tags
     * @param  array<string, mixed>  $attributes
     */
    public function test_a_reminder_whose_time_has_passed_is_red_but_one_due_later_today_is_amber(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $today = $this->reminder('Earlier today', [], ['due_at' => now()->setTime(8, 0)]);
        $yesterday = $this->reminder('Yesterday', [], ['due_at' => now()->subDay()]);
        $later = $this->reminder('Later today', [], ['due_at' => now()->setTime(18, 0)]);

        $this->assertTrue($today->isLate());
        $this->assertTrue($today->isDueToday());
        $this->assertFalse($later->isLate());
        $this->assertTrue($later->isDueToday());
        $this->assertTrue($yesterday->isLate());
        $this->assertFalse($yesterday->isDueToday());

        $html = $this->get(route('reminders.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'border-red-500/50'));
        $this->assertSame(1, substr_count($html, 'border-amber-500/30'));
    }

    private function reminder(string $title, array $tags = [], array $attributes = []): Reminder
    {
        $reminder = Reminder::factory()->create(['title' => $title] + $attributes);
        $reminder->syncTagNames($tags);

        return $reminder;
    }
}
