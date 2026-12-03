<?php

namespace App\Services\Bookkeeping;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The only place entries are written, so the rules hold for the web forms and MCP alike. */
class Ledger
{
    public function __construct(private TaxCalendar $calendar) {}

    /**
     * Book a balanced entry. A repeated request key returns the entry booked the first time.
     *
     * @param  array<string, mixed>  $entry  date (Y-m-d), description and the other journal entry attributes
     * @param  list<array{account: string, debit?: int, credit?: int, box?: ?string, box_role?: ?string, box_amount?: ?int}>  $lines
     */
    public function post(User $user, array $entry, array $lines): JournalEntry
    {
        return DB::transaction(function () use ($user, $entry, $lines): JournalEntry {
            // Held until commit, so two entries booked at once cannot take the same number.
            User::whereKey($user->id)->lockForUpdate()->first();

            if (isset($entry['request_key'])) {
                $existing = JournalEntry::where('user_id', $user->id)->where('request_key', $entry['request_key'])->first();

                if ($existing !== null) {
                    // A double submit gets the first entry back; a reused form with other content must not vanish.
                    if (! $this->isSame($existing, $entry, $this->rows($user, $lines))) {
                        $this->refuse('request_key', "This form was already booked as entry {$existing->year}-".str_pad((string) $existing->number, 4, '0', STR_PAD_LEFT).'. Check the fields and book again to add another entry.');
                    }

                    return $existing;
                }
            }

            if ($entry['date'] < config('bookkeeping.start_date')) {
                $this->refuse('date', 'The books start on '.config('bookkeeping.start_date').'.');
            }

            $rows = $this->rows($user, $lines);
            $boxes = array_filter(array_column($rows, 'box'));

            if ($boxes !== [] && $this->calendar->isLocked($user, $entry['date'])) {
                $this->refuse('date', 'That quarter has been filed. Date this in the current quarter.');
            }

            if ($this->calendar->isYearLocked($user, $entry['date'])) {
                $this->refuse('date', 'The income tax return of that year has been filed. Date this in the current year.');
            }

            $day = Carbon::parse($entry['date']);
            $year = $day->year;

            // EU business and one-stop shop sales bring a filing of their own.
            foreach (['3b' => 'icp', 'OSS' => 'oss'] as $box => $kind) {
                if (in_array($box, $boxes, true)) {
                    $this->calendar->ensure($user, $kind, $year, $day->quarter);
                }
            }

            $booked = JournalEntry::create([
                ...$entry,
                'user_id' => $user->id,
                'year' => $year,
                'number' => (int) JournalEntry::where('user_id', $user->id)->where('year', $year)->max('number') + 1,
            ]);
            $booked->lines()->createMany($rows);

            return $booked;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function rows(User $user, array $lines): array
    {
        if (count($lines) < 2) {
            $this->refuse('lines', 'An entry needs at least two lines.');
        }

        $accounts = LedgerAccount::where('user_id', $user->id)->pluck('id', 'code');
        $rows = [];

        foreach ($lines as $line) {
            $debit = $line['debit'] ?? 0;
            $credit = $line['credit'] ?? 0;

            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                $this->refuse('lines', 'Each line needs one amount above zero, either debit or credit.');
            }

            $rows[] = [
                'ledger_account_id' => $accounts[$line['account']] ?? $this->refuse('lines', "Unknown account {$line['account']}."),
                'debit' => $debit,
                'credit' => $credit,
                'box' => $line['box'] ?? null,
                'box_role' => $line['box_role'] ?? null,
                'box_amount' => $line['box_amount'] ?? null,
            ];
        }

        if (array_sum(array_column($rows, 'debit')) !== array_sum(array_column($rows, 'credit'))) {
            $this->refuse('lines', 'Debit and credit are not equal.');
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<array<string, mixed>>  $rows
     */
    private function isSame(JournalEntry $existing, array $entry, array $rows): bool
    {
        $amounts = fn (iterable $lines): array => collect($lines)
            ->map(fn ($line) => $line['ledger_account_id'].':'.$line['debit'].':'.$line['credit'])
            ->sort()->values()->all();

        return $existing->date->toDateString() === $entry['date']
            && $existing->description === $entry['description']
            && $existing->counterparty === ($entry['counterparty'] ?? null)
            && $amounts($existing->lines) === $amounts($rows);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
