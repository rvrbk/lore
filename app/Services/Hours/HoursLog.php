<?php

namespace App\Services\Hours;

use App\Models\Client;
use App\Models\JournalEntry;
use App\Models\Scopes\OwnedByUserScope;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The rules for clients and hours, shared by the web screens and MCP. */
class HoursLog
{
    /** The urencriterium: hours a year spent on the business. It is not reduced for a year started part-way. */
    public const TARGET_HOURS = 1225;

    public function __construct(private HoursReminder $reminder) {}

    /** @param  array<string, mixed>  $data  name, rate in cents, country, vat_number */
    public function addClient(User $user, array $data): Client
    {
        return $this->locked($user, fn () => Client::create($this->clientData($user, $data) + ['user_id' => $user->id, 'workspace_id' => $user->workspace_id]));
    }

    /** @param  array<string, mixed>  $data  any of name, rate, country, vat_number, archived */
    public function updateClient(Client $client, array $data): Client
    {
        return $this->locked($client->user, function () use ($client, $data): Client {
            $values = $this->clientData($client->user, $data + $client->only(['name', 'rate', 'country', 'vat_number', 'street', 'postal_code', 'city', 'email']), $client);

            if (array_key_exists('archived', $data)) {
                $values['archived_at'] = $data['archived'] ? ($client->archived_at ?? now()) : null;
            }

            $client->update($values);

            return $client;
        });
    }

    /** @param  array<string, mixed>  $data  date, minutes, description, client_id, billable, rate in cents, request_key */
    public function log(User $user, array $data): TimeEntry
    {
        $entry = $this->locked($user, function () use ($user, $data): TimeEntry {
            if (filled($data['request_key'] ?? null)) {
                $existing = TimeEntry::where('user_id', $user->id)->where('request_key', $data['request_key'])->first();

                if ($existing !== null) {
                    // A double submit gets the first entry back; a reused form with other hours must not vanish.
                    if ($existing->date->toDateString() !== ($data['date'] ?? null) || $existing->minutes !== ($data['minutes'] ?? null) || $existing->description !== ($data['description'] ?? null)) {
                        $this->refuse('request_key', 'This form was already saved. Check the fields and save again to add another entry.');
                    }

                    return $existing;
                }
            }

            return TimeEntry::create($this->entryData($user, $data) + ['user_id' => $user->id, 'request_key' => $data['request_key'] ?? null]);
        });

        $this->reminder->ensure($user);

        return $entry;
    }

    /** @param  array<string, mixed>  $data  what changes; the rest is kept */
    public function update(TimeEntry $entry, array $data): TimeEntry
    {
        return $this->locked($entry->user, function () use ($entry, $data): TimeEntry {
            $this->refuseBilled($entry->refresh());

            $current = $entry->only(['minutes', 'description', 'client_id', 'billable', 'rate']) + ['date' => $entry->date->toDateString()];

            // Another client brings its own rate, and its hours are billable unless said otherwise.
            if (array_key_exists('client_id', $data) && $data['client_id'] != $entry->client_id) {
                unset($current['rate'], $current['billable']);
            }

            $entry->update($this->entryData($entry->user, $data + $current, $entry) + ['journal_entry_id' => null]);

            return $entry;
        });
    }

    public function delete(TimeEntry $entry): void
    {
        $this->locked($entry->user, function () use ($entry): void {
            $this->refuseBilled($entry->refresh());
            $entry->delete();
        });
    }

    /** @return Collection<int, TimeEntry> the client's unbilled hours up to and including a day, oldest first */
    public function unbilled(Client $client, string $until): Collection
    {
        Validator::make(compact('until'), ['until' => ['required', 'date_format:Y-m-d']])->validate();

        return TimeEntry::where('user_id', $client->user_id)->where('client_id', $client->id)->unbilled()
            ->whereDate('date', '<=', $until)->orderBy('date')->orderBy('id')->get();
    }

    /**
     * Cents for these hours, rounded once on the total.
     *
     * @param  iterable<TimeEntry>  $entries
     */
    public function amount(iterable $entries): int
    {
        return intdiv(collect($entries)->sum(fn (TimeEntry $entry) => $entry->minutes * $entry->rate) + 30, 60);
    }

    /**
     * Changes when the hours on a billing form are no longer what they were.
     *
     * @param  Collection<int, TimeEntry>  $entries
     */
    public function fingerprint(Collection $entries): string
    {
        return hash('sha256', $entries->sortBy('id')->map(fn (TimeEntry $e) => "{$e->id}:{$e->minutes}:{$e->rate}")->implode(','));
    }

    /**
     * Book the income for a client's unbilled hours and link them to it, or do neither.
     *
     * @param  callable(): JournalEntry  $book
     */
    public function bill(User $user, string $fingerprint, Client $client, string $until, ?string $requestKey, callable $book): JournalEntry
    {
        return $this->locked($user, function () use ($user, $fingerprint, $client, $until, $requestKey, $book): JournalEntry {
            if ($requestKey !== null) {
                $existing = JournalEntry::where('user_id', $user->id)->where('request_key', $requestKey)->first();

                if ($existing !== null) {
                    if (! TimeEntry::where('journal_entry_id', $existing->id)->where('client_id', $client->id)->exists()) {
                        $this->refuse('request_key', 'This form was already booked. Check the fields and book again.');
                    }

                    return $existing;
                }
            }

            $entries = $this->unbilled($client, $until);

            if ($entries->isEmpty() || ! hash_equals($this->fingerprint($entries), $fingerprint)) {
                $this->refuse('hours', 'These hours were billed or changed in the meantime. Start again from the Hours screen.');
            }

            $booked = $book();
            TimeEntry::whereKey($entries->modelKeys())->update(['journal_entry_id' => $booked->id]);

            return $booked;
        });
    }

    /** Hours invoiced elsewhere: nothing is booked. */
    public function markBilled(Client $client, string $until): int
    {
        return $this->locked($client->user, function () use ($client, $until): int {
            $entries = $this->unbilled($client, $until);
            TimeEntry::whereKey($entries->modelKeys())->update(['billed_externally_on' => today()->toDateString(), 'journal_entry_id' => null]);

            return $entries->count();
        });
    }

    public function unmarkBilled(TimeEntry $entry): void
    {
        $this->locked($entry->user, function () use ($entry): void {
            if ($entry->refresh()->billed_externally_on === null) {
                $this->refuse('entry', 'These hours were not marked as billed. Hours booked as income are freed by deleting that entry.');
            }

            $entry->update(['billed_externally_on' => null]);
        });
    }

    /**
     * The year against the urencriterium, and what is still to bill (of any year).
     *
     * Hours stay with the person who worked them. The workspace's hours are all its members' hours added up.
     *
     * @return array{year: int, minutes: int, client_minutes: int, other_minutes: int, target_minutes: int, months: array<int, int>, unbilled: list<array{client_id: int, client: string, minutes: int, amount: int, from: string}>, workspace_minutes: int, members: list<array{name: string, minutes: int}>}
     */
    public function summary(User $user, int $year): array
    {
        $entries = $this->ofYear($user, $year);
        $minutes = (int) $entries->sum('minutes');
        $clientMinutes = (int) $entries->whereNotNull('client_id')->sum('minutes');
        $months = array_fill(1, 12, 0);

        foreach ($entries as $entry) {
            $months[$entry->date->month] += $entry->minutes;
        }

        $members = $this->membersOfYear($user, $year);

        $unbilled = TimeEntry::with('client')->where('user_id', $user->id)->unbilled()->orderBy('date')->get()
            ->groupBy('client_id')
            ->map(fn (Collection $group): array => [
                'client_id' => $group->first()->client_id,
                'client' => $group->first()->client->name,
                'minutes' => (int) $group->sum('minutes'),
                'amount' => $this->amount($group),
                'from' => $group->first()->date->toDateString(),
            ])
            ->sortBy('client')->values()->all();

        return [
            'year' => $year,
            'minutes' => $minutes,
            'client_minutes' => $clientMinutes,
            'other_minutes' => $minutes - $clientMinutes,
            'target_minutes' => self::TARGET_HOURS * 60,
            'months' => $months,
            'unbilled' => $unbilled,
            'workspace_minutes' => array_sum(array_column($members, 'minutes')),
            'members' => $members,
        ];
    }

    /**
     * What each member of the user's workspace worked in the year, most first. Members without hours are left out.
     *
     * @return list<array{name: string, minutes: int}>
     */
    private function membersOfYear(User $user, int $year): array
    {
        $minutes = TimeEntry::withoutGlobalScope(OwnedByUserScope::class)
            ->whereIn('user_id', User::where('workspace_id', $user->workspace_id)->select('id'))
            ->whereDate('date', '>=', "{$year}-01-01")->whereDate('date', '<=', "{$year}-12-31")
            ->groupBy('user_id')->selectRaw('user_id, sum(minutes) as minutes')->pluck('minutes', 'user_id');

        return User::whereIn('id', $minutes->keys())->pluck('username', 'id')
            ->map(fn (string $name, int $id): array => ['name' => $name, 'minutes' => (int) $minutes[$id]])
            ->sortByDesc('minutes')->values()->all();
    }

    /** @return Collection<int, TimeEntry> */
    public function ofYear(User $user, int $year): Collection
    {
        return TimeEntry::with('client')->where('user_id', $user->id)
            ->whereDate('date', '>=', "{$year}-01-01")->whereDate('date', '<=', "{$year}-12-31")
            ->orderBy('date')->orderBy('id')->get();
    }

    private function refuseBilled(TimeEntry $entry): void
    {
        if ($entry->isBilled()) {
            $this->refuse('entry', 'Billed hours cannot be changed. Delete the income entry, or undo "billed", first.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clientData(User $user, array $data, ?Client $client = null): array
    {
        $data['name'] = is_string($data['name'] ?? null) ? trim($data['name']) : ($data['name'] ?? null);

        foreach (['country', 'vat_number'] as $key) {
            if (is_string($data[$key] ?? '')) {
                $data[$key] = strtoupper(preg_replace('/[\s.\-]/', '', $data[$key] ?? '')) ?: null;
            }
        }

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'rate' => ['required', 'integer', 'between:0,10000000'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'vat_number' => ['nullable', 'string', 'regex:/^[A-Z]{2}[A-Z0-9+*]{2,13}$/'],
            'street' => ['nullable', 'string', 'max:200'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:200'],
        ])->validate();

        $taken = Client::where('workspace_id', $user->workspace_id)->when($client, fn ($query) => $query->whereKeyNot($client->id))->pluck('name')
            ->contains(fn (string $name) => mb_strtolower($name) === mb_strtolower($valid['name']));

        if ($taken) {
            $this->refuse('name', 'Your workspace already has a client with this name.');
        }

        return $valid + ['country' => null, 'vat_number' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entryData(User $user, array $data, ?TimeEntry $entry = null): array
    {
        $valid = Validator::make($data, [
            'date' => ['required', 'date_format:Y-m-d'],
            'minutes' => ['required', 'integer', 'between:1,1440'],
            'description' => ['required', 'string', 'max:200'],
            'client_id' => ['nullable', 'integer'],
            'billable' => ['nullable', 'boolean'],
            'rate' => ['nullable', 'integer', 'between:0,10000000'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ])->validate();

        $client = null;

        if (filled($valid['client_id'] ?? null)) {
            $client = Client::where('workspace_id', $user->workspace_id)->find($valid['client_id']) ?? $this->refuse('client_id', 'No such client.');

            if ($client->archived_at !== null && $entry?->client_id !== $client->id) {
                $this->refuse('client_id', 'That client is archived.');
            }
        }

        $day = (int) TimeEntry::where('user_id', $user->id)->whereDate('date', $valid['date'])
            ->when($entry, fn ($query) => $query->whereKeyNot($entry->id))->sum('minutes');

        if ($day + $valid['minutes'] > 1440) {
            $this->refuse('minutes', 'That day would hold more than 24 hours.');
        }

        return [
            'date' => $valid['date'],
            'minutes' => (int) $valid['minutes'],
            'description' => $valid['description'],
            'client_id' => $client?->id,
            'billable' => $client !== null && (bool) ($valid['billable'] ?? true),
            'rate' => $client === null ? null : (int) ($valid['rate'] ?? $client->rate),
        ];
    }

    /**
     * Run a check-then-write step while holding the owner's lock, the same lock bookkeeping takes.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T
     */
    private function locked(User $user, callable $step): mixed
    {
        return DB::transaction(function () use ($user, $step): mixed {
            User::whereKey($user->id)->lockForUpdate()->first();

            return $step();
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
