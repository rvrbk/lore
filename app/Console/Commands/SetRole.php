<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lore:set-role {username : The account to change} {roles : Comma separated, from: admin, user, developer, member}')]
#[Description('Give an account one or more roles, which decide the menu items it can switch between')]
class SetRole extends Command
{
    public function handle(): int
    {
        $roles = array_values(array_filter(array_map('trim', explode(',', $this->argument('roles')))));
        if ($roles === [] || array_diff($roles, array_keys(User::ROLES)) !== []) {
            $this->error('Unknown role. Use any of: '.implode(', ', array_keys(User::ROLES)).'.');

            return self::FAILURE;
        }

        $user = User::where('username', $this->argument('username'))->first();
        if ($user === null) {
            $this->error('No account with that username.');

            return self::FAILURE;
        }

        $user->assignRoles($roles);
        $this->info("{$user->username} now holds: ".implode(', ', $user->roles()).'.');

        return self::SUCCESS;
    }
}
