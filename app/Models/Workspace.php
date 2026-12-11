<?php

namespace App\Models;

use App\Support\Modules;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The tenant: the people who work together and everything they share. Which modules it has decides what its members see.
 */
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    protected $fillable = ['name', 'modules', 'is_operator', 'join_code'];

    protected $attributes = ['is_operator' => false];

    protected static function booted(): void
    {
        // A customer's workspace can be joined with its code; the operator's own cannot, its members are added by an admin.
        static::creating(function (Workspace $workspace) {
            if (! $workspace->is_operator && $workspace->join_code === null) {
                $workspace->join_code = static::newJoinCode();
            }
        });
    }

    public static function newJoinCode(): string
    {
        do {
            $code = Str::lower(Str::random(10));
        } while (static::where('join_code', $code)->exists());

        return $code;
    }

    /** The workspace people may join with this code; none for a blank or unknown code, and never the operator's. */
    public static function joinableWith(?string $code): ?self
    {
        $code = Str::lower(trim((string) $code));

        return $code === '' ? null : static::where('join_code', $code)->where('is_operator', false)->first();
    }

    protected function casts(): array
    {
        return ['modules' => 'array', 'is_operator' => 'boolean'];
    }

    /** The workspace of whoever runs this installation, the one that owns the sites, incidents and everything internal. */
    public static function operator(): ?self
    {
        return static::where('is_operator', true)->oldest('id')->first();
    }

    /**
     * Where a file pasted into a page is stored, if this workspace has it. Files from before workspaces lie in one shared
     * folder; they belong to the operator's workspace.
     */
    public function pageUploadPath(string $filename): ?string
    {
        $disk = Storage::disk('local');

        foreach (array_filter(["uploads/{$this->id}/{$filename}", $this->is_operator ? "uploads/{$filename}" : null]) as $path) {
            if ($disk->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Core is always on; an internal module only exists in the operator's own workspace; the rest must be switched on.
     */
    public function hasModule(string $module): bool
    {
        $tier = Modules::MODULES[$module]['tier'] ?? null;

        return match ($tier) {
            Modules::TIER_CORE => true,
            Modules::TIER_INTERNAL => $this->is_operator && in_array($module, $this->modules ?? [], true),
            Modules::TIER_OPTIONAL => in_array($module, $this->modules ?? [], true),
            default => false,
        };
    }

    /**
     * The modules that can be switched on or off here: the optional ones, and in the operator's own workspace the internal ones too.
     *
     * @return list<string>
     */
    public function toggleableModules(): array
    {
        return array_values(array_filter(Modules::keys(), fn (string $key) => match (Modules::MODULES[$key]['tier']) {
            Modules::TIER_OPTIONAL => true,
            Modules::TIER_INTERNAL => $this->is_operator,
            default => false,
        }));
    }

    /**
     * Switches the given modules on and the other switchable ones off; the core stays on.
     *
     * @param  list<string>  $enabled
     */
    public function setToggleableModules(array $enabled): void
    {
        $toggleable = $this->toggleableModules();
        $kept = array_values(array_diff($this->modules ?? Modules::defaults(), $toggleable));
        $this->update(['modules' => array_values(array_unique([...$kept, ...array_intersect($enabled, $toggleable)]))]);
    }

    /**
     * Switches the given optional modules on and the others off. Core and internal modules are left as they are.
     *
     * @param  list<string>  $enabled
     */
    public function setOptionalModules(array $enabled): void
    {
        $kept = array_values(array_diff($this->modules ?? Modules::defaults(), Modules::optionalKeys()));
        $this->update(['modules' => array_values(array_unique([...$kept, ...array_intersect($enabled, Modules::optionalKeys())]))]);
    }
}
