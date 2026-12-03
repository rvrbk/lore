<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\TaxPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something to file: a quarter's BTW return, ICP list or one-stop shop return, or a year's income tax return. */
class TaxPeriod extends Model
{
    /** @use HasFactory<TaxPeriodFactory> */
    use BelongsToUser, HasFactory;

    public const KINDS = [
        'btw' => 'BTW return',
        'icp' => 'ICP list',
        'oss' => 'One-stop shop return',
        'income_tax' => 'Income tax return',
    ];

    protected $fillable = ['user_id', 'kind', 'year', 'quarter', 'due_on', 'reminder_id', 'reminded_at', 'filed_at', 'snapshot'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'quarter' => 'integer',
            'due_on' => 'date',
            'reminded_at' => 'datetime',
            'filed_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<Reminder, $this> */
    public function reminder(): BelongsTo
    {
        return $this->belongsTo(Reminder::class);
    }
}
