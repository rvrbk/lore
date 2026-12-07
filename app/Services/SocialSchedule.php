<?php

namespace App\Services;

use App\Models\SocialPost;
use Illuminate\Support\Carbon;

/** Each project has one day a week. */
class SocialSchedule
{
    /** The first free day for the project that still leaves a day to look at the preview. */
    public function nextSlot(string $project): Carbon
    {
        $slot = today()->setTimeFromTimeString((string) config('services.linkedin.post_time'));
        $taken = SocialPost::where('project', $project)->where('scheduled_at', '>=', today())->pluck('scheduled_at')
            ->map(fn (Carbon $at) => $at->toDateString())->all();

        while ($slot->dayOfWeekIso !== SocialPost::PROJECTS[$project] || $slot->lt(now()->addDay()) || in_array($slot->toDateString(), $taken, true)) {
            $slot->addDay();
        }

        return $slot;
    }
}
