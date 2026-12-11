<?php

namespace App\Models;

use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The only way into a workspace: a single-use link an admin hands out. Whoever accepts it is approved on the spot.
 */
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const VALID_DAYS = 14;

    protected $fillable = ['workspace_id', 'token', 'email', 'invited_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    /** A fresh invitation to a workspace, optionally locked to one email address. */
    public static function issue(Workspace $workspace, ?User $by, ?string $email = null): self
    {
        return static::create([
            'workspace_id' => $workspace->id,
            'token' => Str::random(40),
            'email' => $email === null || trim($email) === '' ? null : Str::lower(trim($email)),
            'invited_by' => $by?->id,
            'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);
    }

    /** Invitations that are neither used nor expired. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /** The open invitation with this token, if any; a used, expired or unknown token gives nothing. */
    public static function openWithToken(?string $token): ?self
    {
        $token = trim((string) $token);

        return $token === '' ? null : static::open()->where('token', $token)->with('workspace')->first();
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    public function allowsEmail(string $email): bool
    {
        return $this->email === null || Str::lower(trim($email)) === $this->email;
    }

    /** Marks it used by this account; false when someone else got there first. */
    public function accept(User $user): bool
    {
        return static::whereKey($this->id)->whereNull('accepted_at')->update(['accepted_at' => now(), 'accepted_by' => $user->id]) === 1;
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }
}
