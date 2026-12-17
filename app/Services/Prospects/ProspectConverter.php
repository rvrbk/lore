<?php

namespace App\Services\Prospects;

use App\Models\Client;
use App\Models\Prospect;
use App\Services\Hours\HoursLog;
use Illuminate\Support\Facades\DB;

/** Turns a prospect that said yes into a client, so hours and invoices can start. A linked contact carries over to the client. */
class ProspectConverter
{
    public function __construct(private HoursLog $hours) {}

    /** @param  int  $rate  hourly rate in cents, excluding BTW */
    public function convert(Prospect $prospect, int $rate): Client
    {
        abort_if($prospect->client_id !== null, 409, 'This prospect already is a client.');

        return DB::transaction(function () use ($prospect, $rate): Client {
            $client = $this->hours->addClient($prospect->user, [
                'name' => $prospect->name,
                'rate' => $rate,
                'country' => $prospect->country,
                'city' => $prospect->city,
                'email' => $prospect->contact_email,
            ]);

            // The same person stays one contact: the client takes over the prospect's link, so the history stays in one place.
            if ($prospect->contact_id !== null && ! Client::withoutGlobalScopes()->where('contact_id', $prospect->contact_id)->exists()) {
                $client->update(['contact_id' => $prospect->contact_id]);
            }

            $prospect->update(['client_id' => $client->id, 'status' => 'won']);

            return $client;
        });
    }
}
