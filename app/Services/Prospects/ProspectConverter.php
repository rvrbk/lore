<?php

namespace App\Services\Prospects;

use App\Models\Client;
use App\Models\Prospect;
use App\Services\Hours\HoursLog;

/** Turns a prospect that said yes into a client, so hours and invoices can start. */
class ProspectConverter
{
    public function __construct(private HoursLog $hours) {}

    /** @param  int  $rate  hourly rate in cents, excluding BTW */
    public function convert(Prospect $prospect, int $rate): Client
    {
        abort_if($prospect->client_id !== null, 409, 'This prospect already is a client.');

        $client = $this->hours->addClient($prospect->user, [
            'name' => $prospect->name,
            'rate' => $rate,
            'country' => $prospect->country,
            'city' => $prospect->city,
            'email' => $prospect->contact_email,
        ]);

        $prospect->update(['client_id' => $client->id, 'status' => 'won']);

        return $client;
    }
}
