<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\TaxDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A copy of something filed with the Belastingdienst, kept per year and quarter (quarter 0 for a whole year, such as an income tax return). */
class TaxDocument extends Model
{
    /** @use HasFactory<TaxDocumentFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = ['user_id', 'kind', 'year', 'quarter', 'path', 'original_name', 'sha256'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'quarter' => 'integer',
        ];
    }

    /** The kind in words, as on the tax calendar. */
    public function kindLabel(): string
    {
        return TaxPeriod::KINDS[$this->kind] ?? $this->kind;
    }
}
