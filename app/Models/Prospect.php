<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A company that might become a client of verbeek.ug. Becomes a Client only when it says yes. */
class Prospect extends Model
{
    /** @use HasFactory<ProspectFactory> */
    use BelongsToUser, HasFactory;

    public const STATUSES = [
        'new' => 'New',
        'qualified' => 'Qualified',
        'contacted' => 'Contacted',
        'replied' => 'Replied',
        'won' => 'Won',
        'lost' => 'Lost',
        'dismissed' => 'Dismissed',
    ];

    /** Tailwind classes per status: badge colors and the row's left accent. Full class names so Tailwind picks them up. */
    public const STATUS_STYLES = [
        'new' => ['badge' => 'border-sky-500/40 bg-sky-500/15 text-sky-300', 'accent' => 'border-l-sky-500'],
        'qualified' => ['badge' => 'border-violet-500/40 bg-violet-500/15 text-violet-300', 'accent' => 'border-l-violet-500'],
        'contacted' => ['badge' => 'border-amber-500/40 bg-amber-500/15 text-amber-300', 'accent' => 'border-l-amber-500'],
        'replied' => ['badge' => 'border-teal-500/40 bg-teal-500/15 text-teal-300', 'accent' => 'border-l-teal-500'],
        'won' => ['badge' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300', 'accent' => 'border-l-emerald-500'],
        'lost' => ['badge' => 'border-red-500/40 bg-red-500/15 text-red-300', 'accent' => 'border-l-red-500'],
        'dismissed' => ['badge' => 'border-zinc-600/40 bg-zinc-600/15 text-zinc-400', 'accent' => 'border-l-zinc-600'],
    ];

    /** Days after the last contact that a follow-up is due. */
    public const FOLLOW_UP_DAYS = 7;

    /** Stages in which nobody needs to be chased any more. */
    public const CLOSED_STATUSES = ['replied', 'won', 'lost', 'dismissed'];

    /** The verbeek.ug solutions a prospect can be matched with. */
    public const SOLUTIONS = ['payments', 'records-software', 'whatsapp-sms', 'process-monitoring', 'digital-business-card'];

    /** A LinkedIn address: the linkedin.com host (or a country subdomain), so nothing else is stored as a LinkedIn link. */
    public const LINKEDIN_RULE = 'regex:#^(https?://)?([a-z]{2,3}\.)?linkedin\.com/#i';

    protected $fillable = [
        'user_id', 'client_id', 'contact_id', 'name', 'website', 'domain', 'country', 'city', 'industry', 'contact_name', 'contact_role', 'contact_email', 'contact_linkedin', 'company_linkedin',
        'source', 'source_url', 'summary', 'fit_score', 'fit_reasons', 'solution', 'suggested_angle', 'outreach_subject', 'outreach_draft', 'status', 'notes', 'last_contacted_at',
    ];

    protected $attributes = ['status' => 'new', 'source' => 'manual'];

    protected function casts(): array
    {
        return ['fit_score' => 'integer', 'fit_reasons' => 'array', 'last_contacted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(function (Prospect $prospect): void {
            if (in_array($prospect->status, self::CLOSED_STATUSES, true)) {
                $prospect->cancelFollowUp();
            } elseif ($prospect->wasChanged('last_contacted_at') && $prospect->last_contacted_at !== null) {
                $prospect->scheduleFollowUp();
            }
        });

        static::saving(function (Prospect $prospect): void {
            if ($prospect->isDirty('website') || ($prospect->domain === null && $prospect->website !== null)) {
                $prospect->domain = self::domainOf($prospect->website);
            }
        });
    }

    /** The bare host of a web address, without scheme, www or path: how the same company is recognised twice. */
    public static function domainOf(?string $website): ?string
    {
        if (blank($website)) {
            return null;
        }

        $host = parse_url(Str::contains($website, '://') ? $website : 'https://'.$website, PHP_URL_HOST);

        return $host ? Str::lower(Str::after($host, 'www.')) : null;
    }

    /** A web address that is safe to put in a link: always http(s), whatever was typed or found. */
    public static function linkTo(?string $address): ?string
    {
        if (blank($address)) {
            return null;
        }

        $address = trim($address);

        return preg_match('#^https?://#i', $address) ? $address : 'https://'.$address;
    }

    /** Keeps one open reminder to follow up, due a week after the last contact; a new contact moves it. */
    public function scheduleFollowUp(): void
    {
        $due = $this->last_contacted_at->copy()->addDays(self::FOLLOW_UP_DAYS)->setTime(9, 0);

        $reminder = Reminder::withoutGlobalScopes()->where('prospect_id', $this->id)->open()->first();

        if ($reminder === null) {
            Reminder::create([
                'user_id' => $this->user_id,
                'prospect_id' => $this->id,
                'title' => 'Follow up with '.$this->name,
                'notes' => route('prospects.show', $this),
                'due_at' => $due,
            ]);

            return;
        }

        $reminder->update(['due_at' => $due, 'notified_at' => null]);
    }

    /** Finishes the open follow-up: they answered, or the prospect is closed. */
    public function cancelFollowUp(): void
    {
        Reminder::withoutGlobalScopes()->where('prospect_id', $this->id)->open()->update(['completed_at' => now()]);
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @return BelongsTo<Contact, $this> the person behind the prospect, when linked */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<ProspectMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ProspectMessage::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
