<?php

namespace App\Services\Prospects;

use App\Models\Prospect;
use App\Models\User;
use App\Services\Telegram;

use function Illuminate\Support\defer;

/** Runs a prospect search for a user and tells them on Telegram how it went. */
class ProspectSearch
{
    public function __construct(private ProspectFinder $finder, private Telegram $telegram) {}

    /** Starts the search once the response has been sent, because it takes minutes. */
    public function startFor(User $user, ?string $focus): void
    {
        defer(function () use ($user, $focus): void {
            set_time_limit(0);
            $this->run($user, $focus);
        });
    }

    /** @return list<Prospect> the prospects that were saved */
    public function run(User $user, ?string $focus): array
    {
        try {
            $found = $this->finder->search($user, $focus);
        } catch (ProspectSearchFailed $exception) {
            $this->telegram->sendTo($user, '⚠️ Prospect search failed: '.e($exception->getMessage()));

            return [];
        }

        $lines = array_map(fn ($prospect) => '• '.e($prospect->name).' ('.$prospect->fit_score.')', array_slice($found, 0, 5));
        $unreachable = $this->finder->unreachable === []
            ? ''
            : "\nSkipped, website not reachable: ".e(implode(', ', $this->finder->unreachable));
        $this->telegram->sendTo($user, $found === []
            ? 'Prospect search finished: nothing new found.'.$unreachable
            : 'Prospect search found '.count($found)." new:\n".implode("\n", $lines).$unreachable."\n".route('prospects.index'));

        return $found;
    }
}
