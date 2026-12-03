<?php

namespace App\Services\Bookkeeping;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * An entry as it is typed: amounts as text. The web forms and MCP book through this, and an edit starts from
 * what the form looked like that produced the entry.
 */
class EntryForm
{
    public function __construct(private Bookings $bookings, private Ledger $ledger) {}

    /** The form an entry belongs to. */
    public function type(JournalEntry $entry): string
    {
        return match (true) {
            $entry->settles_id !== null || $entry->treatment === null => 'journal',
            str_starts_with($entry->treatment, 'sale_') => 'income',
            default => 'expense',
        };
    }

    /** @param  array<string, mixed>  $input  already checked to hold text (and, for a journal, lines of text) */
    public function book(User $user, string $type, array $input): JournalEntry
    {
        if ($type === 'journal') {
            $lines = collect($input['lines'] ?? [])
                ->filter(fn (array $line) => filled($line['account'] ?? null) || filled($line['debit'] ?? null) || filled($line['credit'] ?? null))
                ->map(fn (array $line): array => [
                    'account' => (string) ($line['account'] ?? ''),
                    'debit' => $this->cents($line['debit'] ?? null, 'lines') ?? 0,
                    'credit' => $this->cents($line['credit'] ?? null, 'lines') ?? 0,
                ])
                ->values()->all();

            return $this->ledger->post($user, array_intersect_key($input, array_flip(['date', 'description', 'request_key'])), $lines);
        }

        return $this->bookings->{$type}($user, [
            ...$input,
            'amount' => $this->cents($input['amount'] ?? null, 'amount'),
            'btw' => $this->cents($input['btw'] ?? null, 'btw'),
            'foreign_rate' => $this->cents($input['foreign_rate'] ?? null, 'foreign_rate'),
        ]);
    }

    /** Typed euros to cents, null when empty. */
    public function cents(mixed $input, string $field): ?int
    {
        if (blank($input)) {
            return null;
        }

        try {
            return Money::parse((string) $input);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    /**
     * What the form looked like that produced this entry. A BTW amount that is just the rate applied is left empty,
     * so changing the amount recalculates it.
     *
     * @return array<string, mixed>
     */
    public function values(JournalEntry $entry): array
    {
        $entry->loadMissing('lines.account');
        $money = fn (int $cents): string => $cents === 0 ? '' : Money::format($cents);
        $line = fn (callable $matches): ?JournalLine => $entry->lines->first($matches);

        $values = $entry->only(['description', 'counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'supply']) + [
            'date' => $entry->date->toDateString(),
            'foreign_rate' => $money((int) $entry->foreign_rate),
            'lines' => $entry->lines->map(fn (JournalLine $l) => ['account' => $l->account->code, 'debit' => $money($l->debit), 'credit' => $money($l->credit)])->all(),
        ];

        if ($this->type($entry) === 'journal') {
            return $values;
        }

        $sale = $this->type($entry) === 'income';
        $category = $line(fn (JournalLine $l) => $sale ? $l->account->type === 'income' : ($l->debit > 0 && $l->account->code !== '1500'));
        $btwLine = $line(fn (JournalLine $l) => $l->account->code === ($sale ? '1510' : '1500'));
        $paid = $line(fn (JournalLine $l) => in_array($l->account->code, ['1000', '0510', '1300', '1600'], true));
        $amount = $sale ? (int) $category?->credit : (int) $category?->debit;
        $btw = $sale ? (int) $btwLine?->credit : (int) $btwLine?->debit;
        $rate = $amount && $btw && abs($btw * 100 - $amount * 9) < 100 ? 9 : 21;
        $percentage = match (BtwTreatment::from($entry->treatment)->formRate()) {
            'field' => $sale ? (int) $entry->foreign_rate : $rate * 100,
            default => (int) BtwTreatment::from($entry->treatment)->formRate() * 100,
        };

        return $values + [
            'amount' => $money($amount),
            'btw' => $btw === intdiv($amount * $percentage + 5000, 10000) ? '' : $money($btw),
            'rate' => $rate,
            'category' => $category?->account->code,
            'paid' => match ($paid?->account->code) {
                '1000' => 'bank',
                '0510' => 'private',
                default => 'unpaid',
            },
        ];
    }
}
