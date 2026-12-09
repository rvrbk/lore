<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Prospects\ProspectSearch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('prospects:search {--focus= : Aim the search, e.g. "NGOs in Kampala"}')]
#[Description('Searches the web with AI for possible verbeek.ug clients, for every admin with a prospect profile')]
class SearchProspects extends Command
{
    public function handle(ProspectSearch $search): int
    {
        foreach (User::where('role', User::ROLE_ADMIN)->get() as $admin) {
            $found = $search->run($admin, $this->option('focus') ?: null);
            $this->info($admin->name.': '.count($found).' new prospects');
        }

        return self::SUCCESS;
    }
}
