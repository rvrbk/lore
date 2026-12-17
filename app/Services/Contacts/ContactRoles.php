<?php

namespace App\Services\Contacts;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Prospect;
use App\Models\User;
use App\Services\Hours\HoursLog;
use Illuminate\Support\Facades\DB;

/** Gives a contact the roles of prospect and client, and links the clients and prospects that already exist. */
class ContactRoles
{
    public function __construct(private HoursLog $hours) {}

    /** The contact becomes a prospect: the pipeline fields start empty, who they are stays on the contact. */
    public function makeProspect(Contact $contact, User $user): Prospect
    {
        abort_if($contact->prospect()->exists(), 409, 'This contact already is a prospect.');

        $domain = Prospect::domainOf($contact->website);
        abort_if($domain !== null && Prospect::withoutGlobalScopes()->where('user_id', $user->id)->where('domain', $domain)->exists(), 409, 'A prospect with the website '.$domain.' already exists.');

        return Prospect::create([
            'user_id' => $user->id,
            'contact_id' => $contact->id,
            'name' => $contact->company ?: $contact->name,
            'website' => $contact->website,
            'country' => $contact->country,
            'contact_name' => $contact->name,
            'contact_role' => $contact->role_title,
            'contact_email' => $contact->email,
            'contact_linkedin' => $contact->linkedin_url,
            'source' => 'manual',
        ]);
    }

    /** The contact becomes a client: billing fields are asked for, the rest is filled in from the contact. @param  int  $rate  hourly rate in cents, excluding BTW */
    public function makeClient(Contact $contact, User $user, int $rate): Client
    {
        abort_if($contact->client()->exists(), 409, 'This contact already is a client.');

        return DB::transaction(function () use ($contact, $user, $rate): Client {
            $client = $this->hours->addClient($user, [
                'name' => $contact->company ?: $contact->name,
                'rate' => $rate,
                'country' => $contact->country,
                'email' => $contact->email,
            ]);
            $client->update(['contact_id' => $contact->id]);

            return $client;
        });
    }

    /** Links an existing client or prospect to a contact, or unlinks it when the contact is null. */
    public function link(Client|Prospect $record, ?Contact $contact): void
    {
        if ($contact !== null) {
            $taken = $record instanceof Client ? $contact->client()->whereKeyNot($record->id)->exists() : $contact->prospect()->whereKeyNot($record->id)->exists();
            abort_if($taken, 409, 'This contact already is a '.($record instanceof Client ? 'client' : 'prospect').'.');
        }

        $record->update(['contact_id' => $contact?->id]);
    }

    /**
     * Gives every client and prospect that has an email but no contact one: the contact with the same email in the workspace, or a new one.
     * Safe to run twice, because only unlinked records are looked at.
     *
     * @return array{linked: int, created: int, without_email: list<string>}
     */
    public function backfill(): array
    {
        $result = ['linked' => 0, 'created' => 0, 'without_email' => []];

        foreach ([Client::class, Prospect::class] as $model) {
            $isClient = $model === Client::class;

            $model::withoutGlobalScopes()->whereNull('contact_id')->with('user')->orderBy('id')->each(function (Client|Prospect $record) use ($isClient, &$result): void {
                $email = $isClient ? $record->email : $record->contact_email;
                $label = ($isClient ? 'client' : 'prospect').' #'.$record->id.' '.$record->name;

                if (blank($email)) {
                    $result['without_email'][] = $label;

                    return;
                }

                $workspaceId = $isClient ? $record->workspace_id : $record->user?->workspace_id;
                if ($workspaceId === null) {
                    $result['without_email'][] = $label.' (no workspace)';

                    return;
                }

                $contact = Contact::withoutGlobalScopes()->where('workspace_id', $workspaceId)->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
                $taken = $contact !== null && ($isClient ? $contact->client()->exists() : $contact->prospect()->exists());

                if ($taken) {
                    $result['without_email'][] = $label.' (its contact already has another '.($isClient ? 'client' : 'prospect').')';

                    return;
                }

                if ($contact === null) {
                    $contact = Contact::withoutGlobalScopes()->create([
                        'workspace_id' => $workspaceId,
                        'user_id' => $record->user_id,
                        'name' => $isClient ? $record->name : ($record->contact_name ?: $record->name),
                        'company' => $isClient || $record->contact_name === null ? null : $record->name,
                        'role_title' => $isClient ? null : $record->contact_role,
                        'email' => $email,
                        'linkedin_url' => $isClient ? null : $record->contact_linkedin,
                        'website' => $isClient ? null : $record->website,
                        'country' => $record->country,
                        'type' => 'other',
                    ]);
                    $result['created']++;
                }

                $record->update(['contact_id' => $contact->id]);
                $result['linked']++;
            });
        }

        return $result;
    }
}
