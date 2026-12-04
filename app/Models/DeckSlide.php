<?php

namespace App\Models;

use Database\Factories\DeckSlideFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeckSlide extends Model
{
    /** @use HasFactory<DeckSlideFactory> */
    use HasFactory;

    protected $fillable = ['deck_id', 'position', 'layout', 'ledger_entry_id', 'body'];

    public function deck(): BelongsTo
    {
        return $this->belongsTo(Deck::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'ledger_entry_id');
    }
}
