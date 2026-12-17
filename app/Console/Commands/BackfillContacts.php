<?php

namespace App\Console\Commands;

use App\Services\Contacts\ContactRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('contacts:backfill')]
#[Description('Give every client and prospect that has an email but no contact one, matching on email within the workspace')]
class BackfillContacts extends Command
{
    public function handle(ContactRoles $roles): int
    {
        $result = $roles->backfill();

        $this->info("Linked {$result['linked']} records to a contact, {$result['created']} of them to a new contact.");

        foreach ($result['without_email'] as $label) {
            $this->warn("Link by hand: {$label}");
        }

        return self::SUCCESS;
    }
}
