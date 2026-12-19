<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\Rule;

/**
 * A person in the business network: partner, consultant, supplier. The one identity of someone who may also be a client or a prospect,
 * which are roles pointing at the contact: the contact owns who they are, the prospect the pipeline, the client the billing.
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToWorkspace, HasFactory, HasTags;

    public const TYPES = [
        'partner' => 'Partner',
        'consultant' => 'Consultant',
        'supplier' => 'Supplier',
        'network' => 'Network',
        'other' => 'Other',
    ];

    protected $attributes = ['type' => 'network'];

    protected $fillable = [
        'user_id', 'workspace_id', 'name', 'company', 'role_title', 'expertise', 'email', 'phone', 'linkedin_url', 'website', 'country', 'type', 'met_via', 'notes', 'follow_up_on', 'archived_at',
    ];

    /** @return HasMany<Upload, $this> the files filed under this contact, newest first */
    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class)->latest()->latest('id');
    }

    protected function casts(): array
    {
        return ['follow_up_on' => 'date', 'archived_at' => 'datetime'];
    }

    /**
     * The rules for a contact, shared by the page and the tools.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'company' => ['nullable', 'string', 'max:200'],
            'role_title' => ['nullable', 'string', 'max:200'],
            'expertise' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:200'],
            'phone' => ['nullable', 'string', 'max:50'],
            'linkedin_url' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'met_via' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'follow_up_on' => ['nullable', 'date'],
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact): void {
            if (filled($contact->email)) {
                $contact->email = mb_strtolower(trim($contact->email));
            }
        });

        static::saved(function (Contact $contact): void {
            if ($contact->wasRecentlyCreated || $contact->wasChanged(['follow_up_on', 'archived_at', 'name'])) {
                $contact->syncFollowUp();
            }
        });
    }

    /** Keeps one open reminder on the follow-up date; no date, or an archived contact, finishes it. */
    public function syncFollowUp(): void
    {
        $reminder = Reminder::withoutGlobalScopes()->where('contact_id', $this->id)->open()->first();

        if ($this->follow_up_on === null || $this->archived_at !== null || $this->user_id === null) {
            $reminder?->update(['completed_at' => now()]);

            return;
        }

        $due = $this->follow_up_on->copy()->setTime(9, 0);

        if ($reminder === null) {
            Reminder::create([
                'user_id' => $this->user_id,
                'contact_id' => $this->id,
                'title' => 'Follow up with '.$this->name,
                'notes' => route('contacts.show', $this),
                'due_at' => $due,
            ]);

            return;
        }

        $reminder->update(['title' => 'Follow up with '.$this->name, 'due_at' => $due, 'notified_at' => null]);
    }

    /** Whether the workspace already has a contact with this email, ignoring case: one person is one contact. */
    public static function emailTaken(?string $email, ?Contact $except = null): bool
    {
        return filled($email)
            && self::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->when($except, fn (Builder $query) => $query->whereKeyNot($except->id))->exists();
    }

    /** @return list<string> the roles this contact has: client and/or prospect */
    public function roles(): array
    {
        return array_keys(array_filter(['client' => $this->client !== null, 'prospect' => $this->prospect !== null]));
    }

    /** Contacts whose name, company, email or expertise contain the text. */
    public function scopeMatching(Builder $query, ?string $text): void
    {
        $text = trim((string) $text);
        if ($text === '') {
            return;
        }

        $like = '%'.addcslashes(mb_strtolower($text), '%_\\').'%';
        $query->where(fn (Builder $where) => $where
            ->whereRaw('lower(name) like ?', [$like])
            ->orWhereRaw('lower(company) like ?', [$like])
            ->orWhereRaw('lower(email) like ?', [$like])
            ->orWhereRaw('lower(expertise) like ?', [$like]));
    }

    /** Contacts that are (or are not) a client or a prospect. */
    public function scopeWithRole(Builder $query, ?string $role): void
    {
        match ($role) {
            'client' => $query->whereHas('client'),
            'prospect' => $query->whereHas('prospect'),
            'none' => $query->whereDoesntHave('client')->whereDoesntHave('prospect'),
            default => null,
        };
    }

    /** Contacts whose follow-up date has come. */
    public function scopeFollowUpDue(Builder $query): void
    {
        $query->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today());
    }

    /** @return BelongsTo<User, $this> the member who added the contact */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<Client, $this> */
    public function client(): HasOne
    {
        return $this->hasOne(Client::class);
    }

    /** @return HasOne<Prospect, $this> */
    public function prospect(): HasOne
    {
        return $this->hasOne(Prospect::class);
    }

    /** @return HasMany<ContactInteraction, $this> */
    public function interactions(): HasMany
    {
        return $this->hasMany(ContactInteraction::class)->orderByDesc('happened_on')->orderByDesc('id');
    }
}
