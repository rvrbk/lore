<?php

namespace App\Services\Prospects;

use App\Models\Prospect;
use App\Models\ProspectSearchPreset;
use App\Models\ProspectSearchRun;
use App\Models\User;
use App\Services\Telegram;
use Throwable;

use function Illuminate\Support\defer;

/** Runs a prospect search for a user and tells them on Telegram how it went. */
class ProspectSearch
{
    public function __construct(private ProspectFinder $finder, private Telegram $telegram) {}

    /** Starts the search once the response has been sent, because it takes minutes. */
    public function startFor(User $user, ?string $focus, ?ProspectSearchPreset $preset = null): void
    {
        defer(function () use ($user, $focus, $preset): void {
            set_time_limit(0);
            $this->run($user, $focus, $preset);
        });
    }

    /** @return list<Prospect> the prospects that were saved */
    public function run(User $user, ?string $focus, ?ProspectSearchPreset $preset = null): array
    {
        $focus = $preset?->focus ?? $focus;
        $run = ProspectSearchRun::create(['user_id' => $user->id, 'preset_id' => $preset?->id, 'focus' => $focus, 'started_at' => now()]);

        try {
            $found = $this->finder->search($user, $focus);
        } catch (Throwable $exception) {
            $message = $exception instanceof ProspectSearchFailed ? $exception->getMessage() : 'Unexpected error: '.$exception->getMessage();
            $run->update(['status' => ProspectSearchRun::STATUS_FAILED, 'error' => $message, 'finished_at' => now()]);
            $this->telegram->sendTo($user, '⚠️ Prospect search failed: '.e($message));

            return [];
        }

        $run->update([
            'status' => ProspectSearchRun::STATUS_DONE,
            'queries' => $this->finder->queries,
            'candidates' => $this->finder->considered,
            'finished_at' => now(),
        ]);
        $counts = ' ('.count($this->finder->considered).' considered, '.$run->acceptedCount().' added, '.$run->rejectedCount().' rejected)';

        $lines = array_map(fn ($prospect) => '• '.e($prospect->name).' ('.$prospect->fit_score.')', array_slice($found, 0, 5));
        $unreachable = $this->finder->unreachable === []
            ? ''
            : "\nSkipped, website not reachable: ".e(implode(', ', $this->finder->unreachable));
        $this->telegram->sendTo($user, $found === []
            ? 'Prospect search finished: nothing new found'.$counts.'.'.$unreachable
            : 'Prospect search found '.count($found).' new'.$counts.":\n".implode("\n", $lines).$unreachable."\n".route('prospects.index'));

        return $found;
    }
}
