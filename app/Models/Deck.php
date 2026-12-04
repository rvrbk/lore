<?php

namespace App\Models;

use App\Support\PdfStyle;
use Database\Factories\DeckFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deck extends Model
{
    /** @use HasFactory<DeckFactory> */
    use HasFactory;

    protected $fillable = ['title', 'style', 'created_by'];

    protected function casts(): array
    {
        return ['style' => PdfStyle::class];
    }

    public function slides(): HasMany
    {
        return $this->hasMany(DeckSlide::class)->orderBy('position')->orderBy('id');
    }
}
