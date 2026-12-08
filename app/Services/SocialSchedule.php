<?php

namespace App\Services;

use App\Models\SocialPost;
use Illuminate\Support\Carbon;

/** One post a day, whichever the project. */
class SocialSchedule
{
    /** The first day without a post that still leaves a day to look at the preview. */
    public function nextSlot(): Carbon
    {
        $slot = today()->setTimeFromTimeString((string) config('services.linkedin.post_time'));
        $taken = SocialPost::where('scheduled_at', '>=', today())->pluck('scheduled_at')
            ->map(fn (Carbon $at) => $at->toDateString())->all();

        while ($slot->lt(now()->addDay()) || in_array($slot->toDateString(), $taken, true)) {
            $slot->addDay();
        }

        return $slot;
    }
}
