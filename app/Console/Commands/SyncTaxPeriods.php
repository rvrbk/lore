<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Bookkeeping\TaxCalendar;
use App\Services\Hours\HoursReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookkeeping:periods')]
#[Description('Add the coming filing periods and their reminders for every admin who keeps books, and the weekly hours reminder.')]
class SyncTaxPeriods extends Command
{
    public function handle(TaxCalendar $calendar, HoursReminder $hoursReminder): int
    {
        User::where('role', User::ROLE_ADMIN)->whereIn('id', JournalEntry::select('user_id'))->each(function (User $user) use ($calendar, $hoursReminder): void {
            $calendar->sync($user);
            $hoursReminder->ensure($user);
        });

        return self::SUCCESS;
    }
}
