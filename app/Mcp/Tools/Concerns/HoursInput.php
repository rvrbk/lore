<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Client;
use App\Services\Hours\Duration;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Mcp\Request;

trait HoursInput
{
    /** A client by id or name. An unknown one is refused, never created. */
    private function client(mixed $value): Client
    {
        $client = Client::get()->first(fn (Client $client) => (string) $client->id === (string) $value || mb_strtolower($client->name) === mb_strtolower(trim((string) $value)));

        return $client ?? throw ValidationException::withMessages(['client' => 'No such client. Use list-clients-tool, or add it with add-client-tool after asking the user.']);
    }

    /**
     * Tool arguments as the hours rules take them: minutes, a client id and a rate in cents. Needs BookkeepingInput.
     *
     * @param  array<string, array<int, string>>  $rules
     * @return array<string, mixed>
     */
    private function hoursData(Request $request, array $rules): array
    {
        $data = $request->validate($rules);

        if (array_key_exists('time', $data)) {
            try {
                $data['minutes'] = Duration::parse((string) $data['time']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['time' => $exception->getMessage()]);
            }

            unset($data['time']);
        }

        if (array_key_exists('client', $data)) {
            $data['client_id'] = filled($data['client']) ? $this->client($data['client'])->id : null;
            unset($data['client']);
        }

        if (array_key_exists('rate', $data)) {
            $data['rate'] = $this->cents($data['rate'], 'rate');

            // No rate given means the client's own, not none.
            if ($data['rate'] === null) {
                unset($data['rate']);
            }
        }

        return $data;
    }
}
