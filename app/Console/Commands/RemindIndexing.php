<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Services\IndexingReminders;
use App\Services\SearchConsole;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('search-console:indexing-reminders')]
#[Description('Create reminders listing the sitemap URLs of each site that Google has not indexed yet')]
class RemindIndexing extends Command
{
    public function handle(SearchConsole $searchConsole, IndexingReminders $reminders): int
    {
        if (! $searchConsole->isConfigured()) {
            return self::SUCCESS;
        }

        foreach (Monitor::where('show_in_search', true)->orderBy('id')->get() as $monitor) {
            $this->line("{$monitor->name}: {$reminders->remind($monitor)} URL(s) to request.");
        }

        return self::SUCCESS;
    }
}
