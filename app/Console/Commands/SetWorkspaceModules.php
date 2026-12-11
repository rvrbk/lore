<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Support\Modules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lore:workspace-modules {workspace? : The id of the workspace; leave out to list them all} {--enable=* : An optional module to switch on} {--disable=* : An optional module to switch off}')]
#[Description('List the workspaces and their modules, or switch optional modules on or off for one workspace')]
class SetWorkspaceModules extends Command
{
    public function handle(): int
    {
        $id = $this->argument('workspace');

        if ($id === null) {
            $this->table(['Id', 'Name', 'Operator', 'Members', 'Modules'], Workspace::withCount('users')->orderBy('id')->get()->map(fn (Workspace $workspace) => [
                $workspace->id, $workspace->name, $workspace->is_operator ? 'yes' : 'no', $workspace->users_count, implode(', ', $workspace->modules ?? []),
            ])->all());

            return self::SUCCESS;
        }

        $workspace = Workspace::find($id);
        if ($workspace === null) {
            $this->error("There is no workspace with id {$id}.");

            return self::FAILURE;
        }

        $enable = (array) $this->option('enable');
        $disable = (array) $this->option('disable');
        $unknown = array_diff([...$enable, ...$disable], Modules::optionalKeys());
        if ($unknown !== []) {
            $this->error('Not an optional module: '.implode(', ', $unknown).'. Choose from: '.implode(', ', Modules::optionalKeys()).'.');

            return self::FAILURE;
        }

        $current = array_intersect($workspace->modules ?? [], Modules::optionalKeys());
        $workspace->setOptionalModules(array_values(array_diff(array_unique([...$current, ...$enable]), $disable)));
        $this->info("{$workspace->name} now has: ".implode(', ', $workspace->fresh()->modules).'.');

        return self::SUCCESS;
    }
}
