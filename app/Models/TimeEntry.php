<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time worked on a day. It is billed while it is linked to an income entry that has not been reversed, or marked as
 * billed outside Lore.
 */
class TimeEntry extends Model
{
    /** @use HasFactory<TimeEntryFactory> */
    use BelongsToUser, HasFactory;

    public const STATES = ['unbilled' => 'Unbilled', 'billed' => 'Billed', 'not_billable' => 'Not billable'];

    protected $fillable = [
        'user_id', 'client_id', 'date', 'minutes', 'description', 'billable', 'rate', 'journal_entry_id', 'billed_externally_on', 'request_key',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'billed_externally_on' => 'date',
            'billable' => 'boolean',
            'minutes' => 'integer',
            'rate' => 'integer',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function isBilled(): bool
    {
        return $this->billed_externally_on !== null || ($this->journalEntry !== null && $this->journalEntry->reversal === null);
    }

    public function state(): string
    {
        return match (true) {
            $this->isBilled() => 'billed',
            $this->billable => 'unbilled',
            default => 'not_billable',
        };
    }

    /** @param  Builder<TimeEntry>  $query */
    #[Scope]
    protected function billed(Builder $query): void
    {
        $query->where(fn (Builder $either) => $either
            ->whereNotNull('billed_externally_on')
            ->orWhereHas('journalEntry', fn (Builder $entry) => $entry->whereDoesntHave('reversal')));
    }

    /** @param  Builder<TimeEntry>  $query */
    #[Scope]
    protected function unbilled(Builder $query): void
    {
        $query->where('billable', true)
            ->whereNull('billed_externally_on')
            ->whereDoesntHave('journalEntry', fn (Builder $entry) => $entry->whereDoesntHave('reversal'));
    }
}
