<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A receipt or invoice filed with an entry. Like the entry it is never changed or deleted, and it is reached through it. */
class Attachment extends Model
{
    protected $table = 'journal_attachments';

    protected $fillable = ['journal_entry_id', 'path', 'original_name', 'sha256'];

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
