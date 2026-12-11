<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectSearchRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The log of one prospect search: what it asked the web, every candidate it considered and why each was kept or dropped,
 * so an empty result can be told apart from a failed run.
 *
 * @property list<string>|null $queries
 * @property list<array{name: string, website: ?string, market: ?string, score: ?int, accepted: bool, reason: string}>|null $candidates
 */
class ProspectSearchRun extends Model
{
    /** @use HasFactory<ProspectSearchRunFactory> */
    use BelongsToUser, HasFactory;

    public const STATUS_RUNNING = 'running';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    protected $fillable = ['user_id', 'preset_id', 'focus', 'status', 'error', 'queries', 'candidates', 'started_at', 'finished_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['queries' => 'array', 'candidates' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<ProspectSearchPreset, $this> */
    public function preset(): BelongsTo
    {
        return $this->belongsTo(ProspectSearchPreset::class);
    }

    public function acceptedCount(): int
    {
        return count(array_filter($this->candidates ?? [], fn (array $candidate) => $candidate['accepted']));
    }

    public function rejectedCount(): int
    {
        return count($this->candidates ?? []) - $this->acceptedCount();
    }
}
