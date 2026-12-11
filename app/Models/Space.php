<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Scopes\VisiblePageScope;
use App\Models\Scopes\VisibleSpaceScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Space extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['name', 'slug', 'description', 'is_private'];

    protected $attributes = ['is_private' => false];

    protected function casts(): array
    {
        return ['is_private' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new VisibleSpaceScope);

        static::creating(function (Space $space) {
            $space->created_by ??= Auth::id();
            $space->slug = static::uniqueSlug($space->slug ?: $space->name);
        });
    }

    public static function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'space';
        $slug = $base;
        $i = 2;
        // Slugs are unique across all spaces, including those the user cannot see and those of other workspaces.
        while (static::withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<User, $this> who created the space; null for spaces made by the system or by a user who was removed */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Only the creator may change who sees a space. */
    public function canChangePrivacy(User $user): bool
    {
        return ! $this->exists || $this->created_by === $user->id;
    }

    /** Whether someone else wrote a page here, which making the space private would take away from them. */
    public function hasPagesByOthers(User $user): bool
    {
        return $this->pages()->withoutGlobalScope(VisiblePageScope::class)->where('created_by', '!=', $user->id)->exists();
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /**
     * A page whose parent the user cannot see is listed at the root.
     *
     * @return Collection<int|string, Collection<int, Page>> pages grouped by parent id ('' = root)
     */
    public function tree(): Collection
    {
        $pages = $this->pages()->orderBy('position')->orderBy('title')->get();
        $visible = $pages->modelKeys();

        return $pages->groupBy(fn (Page $p) => in_array($p->parent_id, $visible, true) ? $p->parent_id : '');
    }
}
