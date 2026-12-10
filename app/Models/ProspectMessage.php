<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/** One message sent to or received from a prospect, and the channel it went through. */
class ProspectMessage extends Model
{
    /** @use HasFactory<ProspectMessageFactory> */
    use BelongsToUser, HasFactory;

    public const DIRECTIONS = ['sent' => 'Sent', 'received' => 'Received'];

    /** Where the message was sent or received. */
    public const CHANNELS = [
        'email' => 'Email',
        'linkedin' => 'LinkedIn',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
        'phone' => 'Phone call',
        'contact_form' => 'Website contact form',
        'in_person' => 'In person',
        'other' => 'Other',
    ];

    protected $fillable = ['user_id', 'prospect_id', 'direction', 'channel', 'subject', 'body', 'occurred_at'];

    /**
     * The rules for a message, shared by the page and the tools.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(array_keys(self::DIRECTIONS))],
            'channel' => ['required', Rule::in(array_keys(self::CHANNELS))],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    protected static function booted(): void
    {
        static::created(function (ProspectMessage $message): void {
            $prospect = $message->prospect;

            if ($message->direction === 'sent' && ($prospect->last_contacted_at === null || $prospect->last_contacted_at->lt($message->occurred_at))) {
                $prospect->update(['last_contacted_at' => $message->occurred_at]);
            }

            if ($message->direction === 'received') {
                $prospect->cancelFollowUp();
            }
        });
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Prospect, $this> */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
