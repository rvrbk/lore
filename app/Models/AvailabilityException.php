<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\AvailabilityExceptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Overrides the weekly hours of a booking type for one calendar day, or a period of days from date until end_date (in the type's time zone):
 * without times those days are closed, with times those hours apply instead, even on a day that is normally off.
 */
class AvailabilityException extends Model
{
    /** @use HasFactory<AvailabilityExceptionFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = ['booking_type_id', 'date', 'end_date', 'start_time', 'end_time', 'note'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<BookingType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(BookingType::class, 'booking_type_id');
    }

    public function isPeriod(): bool
    {
        return $this->end_date !== null && $this->end_date->ne($this->date);
    }

    /** Whether the given calendar day (Y-m-d) falls in this exception. */
    public function covers(string $day): bool
    {
        return $day >= $this->date->format('Y-m-d') && $day <= ($this->end_date ?? $this->date)->format('Y-m-d');
    }

    public function isClosed(): bool
    {
        return blank($this->start_time) || blank($this->end_time);
    }
}
