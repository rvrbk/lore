<?php

namespace App\Services;

use App\Models\SocialPost;
use Illuminate\Support\Carbon;

/** Two posts a day, whichever the project, at the configured posting times. */
class SocialSchedule
{
    /** The first slot without a post that still leaves a day to look at the preview. */
    public function nextSlot(): Carbon
    {
        $times = $this->postTimes();
        $taken = SocialPost::where('scheduled_at', '>=', today())->pluck('scheduled_at')
            ->map(fn (Carbon $at) => $at->format('Y-m-d H:i'))->all();
        $earliest = now()->addDay();

        for ($day = today(); ; $day = $day->copy()->addDay()) {
            foreach ($times as $time) {
                $slot = $day->copy()->setTimeFromTimeString($time);

                if ($slot->gte($earliest) && ! in_array($slot->format('Y-m-d H:i'), $taken, true)) {
                    return $slot;
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function postTimes(): array
    {
        $times = array_values(array_filter(array_map('trim', explode(',', (string) config('services.linkedin.post_times')))));
        sort($times);

        return $times === [] ? ['09:00'] : $times;
    }
}
