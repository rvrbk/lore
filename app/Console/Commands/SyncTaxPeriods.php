<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Bookkeeping\TaxCalendar;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookkeeping:periods')]
#[Description('Add the coming filing periods and their reminders for every admin who keeps books.')]
class SyncTaxPeriods extends Command
{
    public function handle(TaxCalendar $calendar): int
    {
        User::where('role', User::ROLE_ADMIN)->whereIn('id', JournalEntry::select('user_id'))->each(fn (User $user) => $calendar->sync($user));

        return self::SUCCESS;
    }
}
