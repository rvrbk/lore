<?php

namespace App\Models;

use Database\Factories\ContactInteractionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/** One time the user was in touch with a contact, and how. */
class ContactInteraction extends Model
{
    /** @use HasFactory<ContactInteractionFactory> */
    use HasFactory;

    public const CHANNELS = [
        'linkedin' => 'LinkedIn',
        'email' => 'Email',
        'call' => 'Call',
        'meeting' => 'Meeting',
        'whatsapp' => 'WhatsApp',
        'other' => 'Other',
    ];

    protected $fillable = ['contact_id', 'happened_on', 'channel', 'note'];

    protected function casts(): array
    {
        return ['happened_on' => 'date'];
    }

    /**
     * The rules for an interaction, shared by the page and the tools.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'happened_on' => ['nullable', 'date', 'before_or_equal:today'],
            'channel' => ['required', Rule::in(array_keys(self::CHANNELS))],
            'note' => ['required', 'string', 'max:5000'],
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
