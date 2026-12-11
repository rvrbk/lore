<?php

namespace App\Models;

use App\Support\Modules;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['username', 'email', 'password', 'job_scout_email'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_USER = 'user';

    /** Admins are always subscribed to every monitor, now and for monitors added later. */
    public const ROLE_ADMIN = 'admin';

    /** Sees the tools for running and shipping sites. */
    public const ROLE_DEVELOPER = 'developer';

    /** Sees only the everyday workspace: board, reminders, assets, tags and scheduling. */
    public const ROLE_MEMBER = 'member';

    /**
     * Every role with the name shown in the app. The role decides which menu items a user sees (see NavMenu::ROLE_ITEMS).
     *
     * @var array<string, string>
     */
    public const ROLES = [
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_USER => 'User',
        self::ROLE_DEVELOPER => 'Developer',
        self::ROLE_MEMBER => 'Member',
    ];

    /** An account that is made without a workspace gets one of its own, with only the core. */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->workspace_id ??= Workspace::create(['name' => "{$user->username}'s workspace", 'modules' => Modules::defaults()])->id;
        });
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Whether the user may use the modules that are kept from ordinary members: company, clients, hours, bookkeeping and the internal ones.
     * In the operator's own workspace that is the admins; in a customer's workspace the operator has switched those modules on
     * for the customer, so its members may use them.
     */
    public function hasRestrictedAccess(): bool
    {
        return $this->isAdmin() || ! ($this->workspace?->is_operator ?? true);
    }

    /** Whether the user's workspace has the module switched on. */
    public function hasModule(string $module): bool
    {
        return $this->workspace?->hasModule($module) ?? false;
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function approve(): void
    {
        $this->forceFill(['approved_at' => now()])->save();
    }

    /**
     * Accounts that registered and wait for an admin to approve them.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('approved_at');
    }

    /** @return HasMany<LedgerAccount, $this> */
    public function ledgerAccounts(): HasMany
    {
        return $this->hasMany(LedgerAccount::class);
    }

    /**
     * Admin rights come from holding the admin role, whichever role is active for the menu. They only count in the operator's own
     * workspace: an admin role on a customer's account opens nothing, so a slip in assigning roles cannot expose other workspaces.
     */
    public function isAdmin(): bool
    {
        return in_array(self::ROLE_ADMIN, $this->roles(), true) && ($this->workspace?->is_operator ?? true);
    }

    /**
     * Every role the account holds, in the order of ROLES.
     *
     * @return list<string>
     */
    public function roles(): array
    {
        $held = $this->roles ?? [$this->role ?? self::ROLE_USER];

        return array_values(array_intersect(array_keys(self::ROLES), $held)) ?: [self::ROLE_USER];
    }

    /** The role whose menu is shown: the one picked with the switcher, else the first the account holds. */
    public function activeRole(): string
    {
        $roles = $this->roles();

        return in_array($this->active_role, $roles, true) ? $this->active_role : $roles[0];
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles(), true);
    }

    /** Picks which of the account's roles shapes the menu. */
    public function switchRole(string $role): void
    {
        abort_unless($this->hasRole($role), 422, 'You do not hold that role.');

        $this->forceFill(['active_role' => $role])->save();
    }

    /** Gives the user the admin role (next to any they hold) and subscribes them to every existing monitor. */
    public function makeAdmin(): void
    {
        $this->assignRoles([self::ROLE_ADMIN, ...$this->roles()]);
    }

    /**
     * Replaces the roles the account holds. Holding admin also subscribes it to every monitor; the active role falls back
     * to the first one held when the account no longer has it.
     *
     * @param  list<string>  $roles
     */
    public function assignRoles(array $roles): void
    {
        $roles = array_values(array_intersect(array_keys(self::ROLES), $roles)) ?: [self::ROLE_USER];
        $isAdmin = in_array(self::ROLE_ADMIN, $roles, true);

        $this->forceFill([
            'roles' => $roles,
            'role' => $isAdmin ? self::ROLE_ADMIN : self::ROLE_USER,
            'active_role' => in_array($this->active_role, $roles, true) ? $this->active_role : null,
        ])->save();

        if ($isAdmin) {
            $this->monitorSubscriptions()->syncWithoutDetaching(Monitor::pluck('id'));
        }
    }

    /**
     * The monitors whose domain expiry reminders this user receives.
     *
     * @return BelongsToMany<Monitor, $this>
     */
    public function monitorSubscriptions(): BelongsToMany
    {
        return $this->belongsToMany(Monitor::class);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Makes ten new recovery codes, keeps only their hashes, and returns the codes to show once.
     *
     * @return list<string>
     */
    public function resetRecoveryCodes(): array
    {
        $codes = array_map(fn () => strtolower(bin2hex(random_bytes(5))).'-'.strtolower(bin2hex(random_bytes(5))), range(1, 10));
        $this->forceFill(['two_factor_recovery_codes' => array_map(fn (string $code) => hash('sha256', $code), $codes)])->save();

        return $codes;
    }

    /** Spends a recovery code: it works once. */
    public function useRecoveryCode(string $code): bool
    {
        $hash = hash('sha256', strtolower(trim($code)));
        $codes = $this->two_factor_recovery_codes ?? [];
        $index = array_search($hash, $codes, true);
        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $this->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    /** @return HasMany<VaultItem, $this> */
    public function vaultItems(): HasMany
    {
        return $this->hasMany(VaultItem::class);
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @return HasMany<WorldClock, $this> */
    public function worldClocks(): HasMany
    {
        return $this->hasMany(WorldClock::class);
    }

    /** @return HasMany<CalendarSource, $this> */
    public function calendarSources(): HasMany
    {
        return $this->hasMany(CalendarSource::class);
    }

    /** @return HasMany<BookingType, $this> */
    public function bookingTypes(): HasMany
    {
        return $this->hasMany(BookingType::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'calendar_colors' => 'array',
            'roles' => 'array',
            'digest_subscribed' => 'boolean',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
