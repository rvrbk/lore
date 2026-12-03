<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One side of a journal entry. It has no owner of its own: reach it through its (owner scoped) entry.
 *
 * `box` and `box_amount` say what the line adds to which box of a return, so a reversal only has to negate them.
 */
class JournalLine extends Model
{
    protected $fillable = ['journal_entry_id', 'ledger_account_id', 'debit', 'credit', 'box', 'box_role', 'box_amount'];

    protected function casts(): array
    {
        return [
            'debit' => 'integer',
            'credit' => 'integer',
            'box_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
