<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A booked entry. It is never changed or deleted: a mistake is corrected by booking its reversal. */
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = [
        'user_id', 'year', 'number', 'date', 'description', 'counterparty', 'country', 'vat_number', 'invoice_number',
        'treatment', 'supply', 'foreign_rate', 'reverses_id', 'settles_id', 'request_key',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    /**
     * Leaves out deleted entries and their reversals. Only pairs on the same date are left out: those net to nothing
     * in every period. A reversal dated later (of a filed entry) changes two periods, so both stay visible.
     *
     * @param  Builder<JournalEntry>  $query
     */
    #[Scope]
    protected function withoutDeleted(Builder $query): void
    {
        $query->whereNotExists(fn ($other) => $other->selectRaw('1')->from('journal_entries as pair')
            ->whereColumn('pair.date', 'journal_entries.date')
            ->where(fn ($either) => $either
                ->whereColumn('pair.reverses_id', 'journal_entries.id')
                ->orWhereColumn('pair.id', 'journal_entries.reverses_id')));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return HasOne<JournalEntry, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function settles(): BelongsTo
    {
        return $this->belongsTo(self::class, 'settles_id');
    }

    /** @return HasMany<JournalEntry, $this> */
    public function settlements(): HasMany
    {
        return $this->hasMany(self::class, 'settles_id');
    }
}
