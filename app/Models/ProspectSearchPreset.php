<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectSearchPresetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A named focus for a prospect search, such as one market or sector of the ideal client, so it need not be typed each time. */
class ProspectSearchPreset extends Model
{
    /** @use HasFactory<ProspectSearchPresetFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = ['user_id', 'name', 'focus', 'generated'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['generated' => 'boolean'];
    }

    /** @return HasOne<ProspectSearchRun, $this> */
    public function lastRun(): HasOne
    {
        return $this->hasOne(ProspectSearchRun::class, 'preset_id')->latestOfMany('started_at');
    }

    /** The preset a user named by id or by name, or null. */
    public static function named(string $idOrName): ?self
    {
        return self::query()->when(ctype_digit($idOrName), fn ($query) => $query->whereKey((int) $idOrName), fn ($query) => $query->whereRaw('lower(name) = ?', [mb_strtolower($idOrName)]))->first();
    }
}
