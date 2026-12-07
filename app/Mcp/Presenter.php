<?php

namespace App\Mcp;

use App\Models\Client;
use App\Models\CompanyProfile;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Page;
use App\Models\Reminder;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Upload;
use App\Services\Bookkeeping\Money;
use App\Services\Hours\Duration;

/**
 * Turns Lore models into the plain arrays the MCP tools return.
 */
class Presenter
{
    /**
     * @return array<string, mixed>
     */
    public static function page(Page $page, bool $withBody = false): array
    {
        $page->loadMissing('space', 'tags');

        return [
            'id' => $page->id,
            'space' => $page->space->slug,
            'parent_id' => $page->parent_id,
            'title' => $page->title,
            'tags' => $page->tags->pluck('name')->all(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ] + ($withBody ? ['body' => $page->body ?? ''] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function task(Task $task): array
    {
        $task->loadMissing('tags', 'reminder');

        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'position' => $task->position,
            'priority' => $task->priority,
            'due_on' => $task->due_on?->toDateString(),
            'recurrence' => $task->recurrence,
            'page_id' => $task->page_id,
            'tags' => $task->tags->pluck('name')->all(),
            'checklist' => $task->checklist ?? [],
            'remind_at' => $task->reminder?->due_at->toIso8601String(),
            'archived' => $task->archived_at !== null,
            'completed_at' => $task->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function entry(JournalEntry $entry): array
    {
        $entry->loadMissing('lines.account', 'reversal', 'attachments');

        return [
            'id' => $entry->id,
            'reference' => $entry->year.'-'.str_pad((string) $entry->number, 4, '0', STR_PAD_LEFT),
            'date' => $entry->date->toDateString(),
            'description' => $entry->description,
            'counterparty' => $entry->counterparty,
            'country' => $entry->country,
            'vat_number' => $entry->vat_number,
            'invoice_number' => $entry->invoice_number,
            'treatment' => $entry->treatment,
            'reverses_id' => $entry->reverses_id,
            'reversed_by_id' => $entry->reversal?->id,
            'settles_id' => $entry->settles_id,
            'attachments' => $entry->attachments->count(),
            'lines' => $entry->lines->map(fn (JournalLine $line): array => [
                'account' => $line->account->code,
                'name' => $line->account->name,
                'debit' => Money::format($line->debit),
                'credit' => Money::format($line->credit),
                'box' => $line->box,
            ])->all(),
        ];
    }

    /**
     * The OB number is left out on purpose: it contains the owner's BSN.
     *
     * @return array<string, mixed>
     */
    public static function company(CompanyProfile $company): array
    {
        return collect(CompanyProfile::rules())->keys()->diff(['ob_number'])
            ->mapWithKeys(fn (string $field) => [$field => $company->$field])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function client(Client $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'rate' => Money::format($client->rate),
            'country' => $client->country,
            'vat_number' => $client->vat_number,
            'archived' => $client->archived_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function timeEntry(TimeEntry $entry): array
    {
        $entry->load('client', 'journalEntry.reversal');

        return [
            'id' => $entry->id,
            'date' => $entry->date->toDateString(),
            'time' => Duration::format($entry->minutes),
            'description' => $entry->description,
            'client' => $entry->client?->name,
            'rate' => $entry->rate === null ? null : Money::format($entry->rate),
            'state' => $entry->state(),
            'income_entry_id' => $entry->state() === 'billed' ? $entry->journal_entry_id : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reminder(Reminder $reminder): array
    {
        return [
            'id' => $reminder->id,
            'title' => $reminder->title,
            'notes' => $reminder->notes,
            'due_at' => $reminder->due_at->toIso8601String(),
            'recurrence' => $reminder->recurrence,
            'page_id' => $reminder->page_id,
            'task_id' => $reminder->task_id,
            'tags' => $reminder->tags->pluck('name')->all(),
            'overdue' => $reminder->isOverdue(),
            'completed_at' => $reminder->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function upload(Upload $upload): array
    {
        $upload->loadMissing('tags');

        return [
            'id' => $upload->id,
            'title' => $upload->title,
            'description' => $upload->description,
            'category' => $upload->category,
            'tags' => $upload->tags->pluck('name')->all(),
            'filename' => $upload->original_name,
            'size_bytes' => $upload->size,
            'added_at' => $upload->created_at?->toIso8601String(),
            'url' => route('library.download', $upload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function socialPost(SocialPost $post): array
    {
        return [
            'id' => $post->id,
            'project' => $post->project,
            'subject' => $post->subject,
            'status' => $post->status,
            'scheduled_at' => $post->scheduled_at->toIso8601String(),
            'published_at' => $post->published_at?->toIso8601String(),
            'body' => $post->body,
            'slides' => $post->slides,
            'error' => $post->error,
            'url' => route('social.edit', $post),
        ];
    }
}
