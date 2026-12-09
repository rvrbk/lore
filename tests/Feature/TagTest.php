<?php

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\Page;
use App\Models\Reminder;
use App\Models\Space;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_tag_names_are_normalised_and_unused_tags_are_removed(): void
    {
        $this->assertSame(['ops', 'on-call', 'v20'], Tag::normalize('Ops, #on call, ops, , V2.0'));

        $space = Space::create(['name' => 'Ops']);
        $page = $space->pages()->create(['title' => 'A']);
        $page->syncTagNames('alpha, beta');
        $this->assertSame('alpha, beta', $page->fresh()->tagList());

        $page->syncTagNames('beta');
        $this->assertSame(['beta'], Tag::pluck('name')->all(), 'A tag nothing uses any more is deleted.');
    }

    public function test_pages_and_tasks_can_be_tagged_browsed_and_filtered(): void
    {
        $space = Space::create(['name' => 'Ops']);
        $this->post(route('pages.store', $space), ['title' => 'Runbook', 'body' => 'x', 'tags' => 'server, Ops'])->assertRedirect();
        $this->post(route('tasks.store'), ['title' => 'Patch box', 'tags' => 'server']);
        $this->post(route('tasks.store'), ['title' => 'Write post', 'tags' => 'blog']);

        $this->get(route('tags.index'))->assertOk()->assertSee('#server')->assertSee('#blog');
        $this->get(route('tags.show', 'server'))->assertOk()->assertSee('Runbook')->assertSee('Patch box')->assertDontSee('Write post');
        $this->get(route('tasks.index', ['tag' => 'server']))->assertOk()->assertSee('Patch box')->assertDontSee('Write post');
        $this->get(route('pages.show', Page::firstOrFail()))->assertSee('#server', false);

        $this->put(route('pages.update', Page::firstOrFail()), ['title' => 'Runbook', 'body' => 'x', 'tags' => '']);
        $this->assertSame('', Page::firstOrFail()->tagList());
        $this->assertSame(['server', 'blog'], Task::with('tags')->get()->flatMap->tags->pluck('name')->all());
    }

    public function test_hashtags_in_a_page_move_to_its_tags_but_not_out_of_code_or_links(): void
    {
        $space = Space::create(['name' => 'Ops']);
        $kept = "# Heading\n\nColour #ff0000, [jump](#setup), https://example.com/?#top and `#inline`.\n\n```sh\n#comment\n```";

        $this->post(route('pages.store', $space), ['title' => 'Runbook #infra', 'body' => "#server Restart it #on-call.\n\n{$kept}", 'tags' => 'ops']);

        $page = Page::firstOrFail();
        $this->assertSame('Runbook', $page->title);
        $this->assertSame("Restart it.\n\n{$kept}", $page->body);
        $this->assertSame('infra, on-call, ops, server', $page->tagList());
    }

    public function test_hashtags_in_a_reminder_move_to_its_tags_and_out_of_its_text(): void
    {
        $due = now()->addDay()->format('Y-m-d\TH:i');

        $this->post(route('reminders.store'), ['title' => 'Call Ada #kampala', 'notes' => 'Ask about #invoice', 'due_at' => $due, 'recurrence' => 'none', 'tags' => 'ops']);

        $reminder = Reminder::firstOrFail();
        $this->assertSame(['Call Ada', 'Ask about'], [$reminder->title, $reminder->notes]);
        $this->assertSame('invoice, kampala, ops', $reminder->tagList());

        $this->put(route('reminders.update', $reminder), ['title' => 'Call Ada back #urgent', 'notes' => 'Ask about', 'due_at' => $due, 'recurrence' => 'none']);

        $this->assertSame('Call Ada back', $reminder->refresh()->title);
        $this->assertSame('invoice, kampala, ops, urgent', $reminder->tagList());
    }

    public function test_a_hashtag_that_cannot_be_saved_stays_in_the_text(): void
    {
        $full = implode(',', array_map(fn (int $number) => "t{$number}", range(1, Tag::MAX_PER_ITEM)));

        $this->post(route('tasks.store'), ['title' => '#solo', 'description' => 'One too many #extra', 'tags' => $full]);

        $this->assertSame(['#solo', 'One too many #extra'], [Task::firstOrFail()->title, Task::firstOrFail()->description]);
    }

    public function test_tag_suggestions_combine_tags_sites_and_pages_without_duplicates(): void
    {
        $space = Space::create(['name' => 'Ops']);
        $space->pages()->create(['title' => 'Server Runbook'])->syncTagNames('server');
        $space->pages()->create(['title' => 'Server']);
        Monitor::create(['name' => 'Fuganda', 'url' => 'https://example.com']);

        $this->getJson(route('tags.suggestions'))
            ->assertOk()
            ->assertExactJson([
                ['name' => 'server', 'kind' => 'tag'],
                ['name' => 'fuganda', 'kind' => 'site'],
                ['name' => 'server-runbook', 'kind' => 'page'],
            ]);
    }
}
