<?php

namespace App\Mcp;

use App\Models\Client;
use App\Models\CompanyProfile;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Page;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\ProspectProfile;
use App\Models\Reminder;
use App\Models\SocialPost;
use App\Models\Space;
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
    public static function space(Space $space): array
    {
        return [
            'slug' => $space->slug,
            'name' => $space->name,
            'description' => $space->description,
            'private' => $space->is_private,
        ];
    }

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
            'private' => $page->is_private,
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
     * @return array<string, mixed>
     */
    public static function invoice(Invoice $invoice): array
    {
        $invoice->loadMissing('client', 'creditNote', 'credits', 'journalEntry');

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status(),
            'client' => $invoice->client->name,
            'brand' => $invoice->brand->value,
            'date' => $invoice->date->toDateString(),
            'supplied_on' => $invoice->supplied_on->toDateString(),
            'due_on' => $invoice->due_on->toDateString(),
            'treatment' => $invoice->treatment,
            'reverse_charged' => $invoice->reverse_charged,
            'category' => $invoice->category,
            'reference' => $invoice->reference,
            'notes' => $invoice->notes,
            'lines' => array_map(fn (array $line): array => [
                'description' => $line['description'],
                'quantity' => Money::format($line['quantity']),
                'unit_price' => Money::format($line['unit_price']),
                'amount' => Money::format($invoice->sign() * Invoice::lineAmount($line)),
            ], $invoice->lines),
            'excluding_btw' => Money::format($invoice->sign() * $invoice->net()),
            'btw' => Money::format($invoice->sign() * $invoice->vat()),
            'total' => Money::format($invoice->total()),
            'currency' => $invoice->currency,
            ...($invoice->isForeignCurrency() ? [
                'billed_total' => $invoice->billedAmount($invoice->billedTotal()),
                'exchange_rate' => $invoice->exchangeRateText(),
                'exchange_rate_date' => $invoice->exchange_rate_date->toDateString(),
            ] : []),
            'entry_id' => $invoice->journal_entry_id,
            'credits_invoice' => $invoice->credits?->number,
            'credited_by' => $invoice->creditNote?->number,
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
            'street' => $client->street,
            'postal_code' => $client->postal_code,
            'city' => $client->city,
            'email' => $client->email,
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
            'contact_id' => $upload->contact_id,
            'tags' => $upload->tags->pluck('name')->all(),
            'filename' => $upload->original_name,
            'size_bytes' => $upload->size,
            'added_at' => $upload->created_at?->toIso8601String(),
            'url' => route('library.download', $upload),
            'share_url' => $upload->shareUrl(),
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
            'graphic' => $post->graphic,
            'error' => $post->error,
            'url' => route('social.edit', $post),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function prospect(Prospect $prospect, bool $full = false): array
    {
        return [
            'id' => $prospect->id,
            'name' => $prospect->name,
            'website' => $prospect->website,
            'country' => $prospect->country,
            'industry' => $prospect->industry,
            'status' => $prospect->status,
            'fit_score' => $prospect->fit_score,
            'solution' => $prospect->solution,
            'contact' => trim(($prospect->contact_name ?? '').' '.($prospect->contact_role ? '('.$prospect->contact_role.')' : '').' '.($prospect->contact_email ?? '')) ?: null,
            'client_id' => $prospect->client_id,
            'url' => route('prospects.show', $prospect),
        ] + ($full ? [
            'city' => $prospect->city,
            'contact_name' => $prospect->contact_name,
            'contact_role' => $prospect->contact_role,
            'contact_email' => $prospect->contact_email,
            'contact_linkedin' => $prospect->contact_linkedin,
            'company_linkedin' => $prospect->company_linkedin,
            'source' => $prospect->source,
            'source_url' => $prospect->source_url,
            'summary' => $prospect->summary,
            'fit_reasons' => $prospect->fit_reasons ?? [],
            'suggested_angle' => $prospect->suggested_angle,
            'outreach_subject' => $prospect->outreach_subject,
            'outreach_draft' => $prospect->outreach_draft,
            'notes' => $prospect->notes,
            'last_contacted_at' => $prospect->last_contacted_at?->toIso8601String(),
            'messages' => $prospect->messages->map(fn (ProspectMessage $message) => self::prospectMessage($message))->all(),
        ] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function contact(Contact $contact, bool $full = false): array
    {
        $contact->loadMissing('client', 'prospect', 'tags');

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'company' => $contact->company,
            'role_title' => $contact->role_title,
            'type' => $contact->type,
            'email' => $contact->email,
            'linkedin_url' => $contact->linkedin_url,
            'tags' => $contact->tags->pluck('name')->all(),
            'roles' => $contact->roles(),
            'client_id' => $contact->client?->id,
            'prospect_id' => $contact->prospect?->id,
            'follow_up_on' => $contact->follow_up_on?->toDateString(),
            'archived' => $contact->archived_at !== null,
            'url' => route('contacts.show', $contact),
        ] + ($full ? [
            'expertise' => $contact->expertise,
            'phone' => $contact->phone,
            'website' => $contact->website,
            'country' => $contact->country,
            'met_via' => $contact->met_via,
            'notes' => $contact->notes,
            'interactions' => $contact->interactions()->limit(20)->get()->map(fn (ContactInteraction $interaction) => self::contactInteraction($interaction))->all(),
        ] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function contactInteraction(ContactInteraction $interaction): array
    {
        return [
            'id' => $interaction->id,
            'contact_id' => $interaction->contact_id,
            'happened_on' => $interaction->happened_on->toDateString(),
            'channel' => $interaction->channel,
            'note' => $interaction->note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function prospectMessage(ProspectMessage $message): array
    {
        return [
            'id' => $message->id,
            'prospect_id' => $message->prospect_id,
            'direction' => $message->direction,
            'channel' => $message->channel,
            'subject' => $message->subject,
            'body' => $message->body,
            'occurred_at' => $message->occurred_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function prospectProfile(?ProspectProfile $profile): array
    {
        return [
            'services' => $profile?->services ?: ProspectProfile::DEFAULT_SERVICES,
            'ideal_client' => $profile?->ideal_client,
            'exclusions' => $profile?->exclusions,
            'ready_to_search' => $profile?->isComplete() === true,
        ];
    }
}
