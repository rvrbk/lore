<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lore:set-role {username : The account to change} {role : One of: admin, user, developer, member}')]
#[Description('Give an account a role, which decides the menu items it sees')]
class SetRole extends Command
{
    public function handle(): int
    {
        $role = $this->argument('role');
        if (! array_key_exists($role, User::ROLES)) {
            $this->error('Unknown role. Use one of: '.implode(', ', array_keys(User::ROLES)).'.');

            return self::FAILURE;
        }

        $user = User::where('username', $this->argument('username'))->first();
        if ($user === null) {
            $this->error('No account with that username.');

            return self::FAILURE;
        }

        $user->assignRole($role);
        $this->info("{$user->username} is now ".User::ROLES[$role].'.');

        return self::SUCCESS;
    }
}
