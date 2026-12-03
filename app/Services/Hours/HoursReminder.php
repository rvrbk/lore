<?php

namespace App\Services\Hours;

use App\Models\Reminder;
use App\Models\User;

/** The weekly nudge to log hours. */
class HoursReminder
{
    public const TITLE = 'Log your hours for this week';

    /** Set up once: a reminder the user later changes or deletes is left alone. */
    public function ensure(User $user): void
    {
        // The conditional update claims the job, so two requests at once cannot make two reminders.
        if (! User::whereKey($user->id)->whereNull('hours_reminded_at')->update(['hours_reminded_at' => now()])) {
            return;
        }

        $friday = today()->isFriday() && now()->hour < 16 ? today() : today()->next('Friday');

        Reminder::create([
            'user_id' => $user->id,
            'title' => self::TITLE,
            'notes' => 'Every hour counts towards the urencriterium, admin too.'."\n".route('hours.index'),
            'due_at' => $friday->setTime(16, 0),
            'recurrence' => 'weekly',
        ]);
    }
}
