<?php

namespace App\Services\Bookkeeping;

use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Turns the everyday actions (income, expense, payment, correction) into ledger lines. */
class Bookings
{
    public const EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    public const SUPPLIES = ['goods' => 'Goods', 'services' => 'Services', 'digital' => 'Digital service'];

    /** How something was paid, and the account that stands for it. Unpaid goes to debtors or creditors. */
    private const MONEY_ACCOUNTS = ['bank' => '1000', 'private' => '0510'];

    public function __construct(private Ledger $ledger, private TaxCalendar $calendar) {}

    /** @param  array<string, mixed>  $data  amount and btw are cents, excluding and of BTW */
    public function income(User $user, array $data): JournalEntry
    {
        $data = $this->validated($user, $data, sale: true);
        $treatment = BtwTreatment::from($data['treatment']);
        $amount = $data['amount'];
        $rate = match ($treatment) {
            BtwTreatment::SaleNlHigh => 2100,
            BtwTreatment::SaleNlLow => 900,
            BtwTreatment::SaleOss => (int) $data['foreign_rate'],
            default => 0,
        };
        $btw = $rate === 0 ? 0 : ($data['btw'] ?? $this->btwOn($amount, $rate));
        $box = $treatment->box();

        $lines = [
            ['account' => self::MONEY_ACCOUNTS[$data['paid']] ?? '1300', 'debit' => $amount + $btw],
            ['account' => $data['category'], 'credit' => $amount] + $this->box($box, 'base', $amount),
        ];

        if ($btw > 0) {
            $lines[] = ['account' => '1510', 'credit' => $btw] + $this->box($box, 'tax', $btw);
        }

        // Numbering and booking happen under one lock, so two sales cannot take the same number.
        return DB::transaction(function () use ($user, $data, $lines): JournalEntry {
            User::whereKey($user->id)->lockForUpdate()->first();

            if (! $this->isRepeat($user, $data)) {
                if (blank($data['invoice_number'] ?? null)) {
                    $data['invoice_number'] = $this->nextInvoiceNumber($user, (int) substr($data['date'], 0, 4));
                } elseif ($this->liveSales($user)->where('invoice_number', $data['invoice_number'])->exists()
                    || Invoice::where('user_id', $user->id)->where('number', $data['invoice_number'])->exists()) {
                    throw ValidationException::withMessages(['invoice_number' => 'You already booked a sale with this invoice number.']);
                }
            }

            return $this->ledger->post($user, $this->entry($data), $lines);
        });
    }

    /**
     * The number after the last sale's, whatever its format. A number that starts with another year, or none at all,
     * starts again at 001 for this year.
     */
    public function nextInvoiceNumber(User $user, int $year): string
    {
        $sales = JournalEntry::where('user_id', $user->id)->where('treatment', 'like', 'sale_%')->whereNotNull('invoice_number');
        // Credit notes take numbers from the same series without being sales.
        $used = (clone $sales)->pluck('invoice_number')
            ->merge(Invoice::where('user_id', $user->id)->whereNotNull('number')->pluck('number'))
            ->flip();
        $last = (string) (clone $sales)->whereNull('reverses_id')->latest('id')->value('invoice_number');
        $otherYear = preg_match('/^(20\d\d)\D/', $last, $start) === 1 && (int) $start[1] !== $year;

        if ($otherYear || preg_match('/^(.*?)(\d{1,9})$/', $last, $parts) !== 1) {
            $parts = [null, $year.'-', '000'];
        }

        $number = (int) $parts[2];

        do {
            $next = $parts[1].str_pad((string) ++$number, strlen($parts[2]), '0', STR_PAD_LEFT);
        } while ($used->has($next));

        return $next;
    }

    /**
     * Sales that still count: not reversed, and not themselves a reversal.
     *
     * @return Builder<JournalEntry>
     */
    private function liveSales(User $user): Builder
    {
        return JournalEntry::where('user_id', $user->id)->where('treatment', 'like', 'sale_%')->whereNull('reverses_id')->doesntHave('reversal');
    }

    /** @param  array<string, mixed>  $data  amount and btw are cents, excluding and of BTW */
    public function expense(User $user, array $data): JournalEntry
    {
        $data = $this->validated($user, $data, sale: false);
        $treatment = BtwTreatment::from($data['treatment']);
        $amount = $data['amount'];
        $hasBtw = $treatment === BtwTreatment::PurchaseNl || $treatment->isReverseCharge();
        $btw = $hasBtw ? ($data['btw'] ?? $this->btwOn($amount, (int) ($data['rate'] ?? 21) * 100)) : 0;
        $paidFrom = self::MONEY_ACCOUNTS[$data['paid']] ?? '1600';

        if ($treatment->isReverseCharge()) {
            // The supplier charged no BTW: it is owed and deducted at the same time.
            $lines = [
                ['account' => $data['category'], 'debit' => $amount] + $this->box($treatment->box(), 'base', $amount),
                ['account' => $paidFrom, 'credit' => $amount],
            ];

            if ($btw > 0) {
                $lines[] = ['account' => '1500', 'debit' => $btw] + $this->box('5b', 'tax', $btw);
                $lines[] = ['account' => '1510', 'credit' => $btw] + $this->box($treatment->box(), 'tax', $btw);
            }
        } else {
            $lines = [['account' => $data['category'], 'debit' => $amount]];

            if ($btw > 0) {
                $lines[] = ['account' => '1500', 'debit' => $btw] + $this->box('5b', 'tax', $btw);
            }

            $lines[] = ['account' => $paidFrom, 'credit' => $amount + $btw];
        }

        return DB::transaction(function () use ($user, $data, $lines): JournalEntry {
            User::whereKey($user->id)->lockForUpdate()->first();

            if (! $this->isRepeat($user, $data) && filled($data['invoice_number'] ?? null) && $this->alreadyBooked($user, $data)) {
                throw ValidationException::withMessages(['invoice_number' => 'This supplier invoice is already booked.']);
            }

            return $this->ledger->post($user, $this->entry($data), $lines);
        });
    }

    /** @param  array<string, mixed>  $data  a repeated form, which the ledger answers with the entry it already booked */
    private function isRepeat(User $user, array $data): bool
    {
        return isset($data['request_key']) && JournalEntry::where('user_id', $user->id)->where('request_key', $data['request_key'])->exists();
    }

    /** @param  array<string, mixed>  $data  whether this supplier's invoice number is on a purchase that still counts */
    private function alreadyBooked(User $user, array $data): bool
    {
        return JournalEntry::where('user_id', $user->id)
            ->where('treatment', 'like', 'purchase_%')
            ->whereNull('reverses_id')
            ->doesntHave('reversal')
            ->where('invoice_number', $data['invoice_number'])
            ->pluck('counterparty')
            ->contains(fn (?string $name) => mb_strtolower((string) $name) === mb_strtolower($data['counterparty']));
    }

    /** Book the payment of an unpaid sale or purchase. */
    public function settle(JournalEntry $entry, string $date, string $paid): JournalEntry
    {
        Validator::make(compact('date', 'paid'), [
            'date' => ['required', 'date_format:Y-m-d'],
            'paid' => ['required', Rule::in(array_keys(self::MONEY_ACCOUNTS))],
        ])->validate();

        return $this->locked($entry, function () use ($entry, $date, $paid): JournalEntry {
            $open = $this->openAmount($entry);

            if ($open === null) {
                throw ValidationException::withMessages(['entry' => 'There is nothing to settle on this entry.']);
            }

            [$account, $amount] = $open;
            $money = ['account' => self::MONEY_ACCOUNTS[$paid]];
            $lines = $account === '1300'
                ? [$money + ['debit' => $amount], ['account' => '1300', 'credit' => $amount]]
                : [['account' => '1600', 'debit' => $amount], $money + ['credit' => $amount]];

            return $this->ledger->post($entry->user, [
                'date' => $date,
                'description' => 'Payment of '.$this->reference($entry).': '.$entry->description,
                'counterparty' => $entry->counterparty,
                'settles_id' => $entry->id,
            ], $lines);
        });
    }

    /**
     * What is still unpaid on an entry.
     *
     * @return array{string, int}|null the debtors or creditors account and the cents open on it
     */
    public function openAmount(JournalEntry $entry): ?array
    {
        if ($entry->reverses_id !== null || $entry->settles_id !== null || $entry->reversal()->exists() || $entry->settlements()->doesntHave('reversal')->exists()) {
            return null;
        }

        foreach ($entry->lines()->with('account')->get() as $line) {
            if ($line->account->code === '1300' && $line->debit > 0 && $entry->treatment !== null) {
                return ['1300', $line->debit];
            }

            if ($line->account->code === '1600' && $line->credit > 0 && $entry->treatment !== null) {
                return ['1600', $line->credit];
            }
        }

        return null;
    }

    /** Correct an entry by booking its mirror image, on its own date unless that quarter has been filed. */
    public function reverse(JournalEntry $entry, ?string $date = null): JournalEntry
    {
        return $this->locked($entry, function () use ($entry, $date): JournalEntry {
            $problem = match (true) {
                $entry->reverses_id !== null => 'A reversal cannot be reversed. Book the entry again instead.',
                $entry->reversal()->exists() => 'This entry has already been reversed.',
                $entry->settlements()->doesntHave('reversal')->exists() => 'Reverse the payment of this entry first.',
                Invoice::where('journal_entry_id', $entry->id)->doesntHave('creditNote')->exists() => 'This entry belongs to an invoice. Credit the invoice instead.',
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['entry' => $problem]);
            }

            $lines = $entry->lines()->with('account')->get()->map(fn (JournalLine $line): array => [
                'account' => $line->account->code,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'box' => $line->box,
                'box_role' => $line->box_role,
                'box_amount' => $line->box_amount === null ? null : -$line->box_amount,
            ])->all();

            $day = $entry->date->toDateString();
            $filed = $this->calendar->isYearLocked($entry->user, $day)
                || ($entry->lines()->whereNotNull('box')->exists() && $this->calendar->isLocked($entry->user, $day));

            return $this->ledger->post($entry->user, [
                'date' => $date ?? ($filed ? today() : $entry->date)->toDateString(),
                'description' => 'Reversal of '.$this->reference($entry).': '.$entry->description,
                'reverses_id' => $entry->id,
                ...$entry->only(['counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'supply', 'foreign_rate']),
            ], $lines);
        });
    }

    /**
     * Edit an entry: reverse it and book the new version in one step, so nothing changes unseen. The receipts and billed hours go along.
     * If the new version is refused, the reversal is rolled back too.
     *
     * @param  callable(): JournalEntry  $book  books the new version
     */
    public function replace(JournalEntry $entry, ?string $requestKey, callable $book): JournalEntry
    {
        return $this->locked($entry, function () use ($entry, $requestKey, $book): JournalEntry {
            if ($requestKey !== null) {
                $existing = JournalEntry::where('user_id', $entry->user_id)->where('request_key', $requestKey)->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            if ($entry->settles_id !== null) {
                throw ValidationException::withMessages(['entry' => 'A payment cannot be edited. Delete it and mark the entry as paid again.']);
            }

            $this->reverse($entry);
            $new = $book();

            foreach ($entry->attachments as $attachment) {
                $new->attachments()->create($attachment->only(['path', 'original_name', 'sha256']));
            }

            // The hours this entry billed stay billed by its new version.
            TimeEntry::where('journal_entry_id', $entry->id)->update(['journal_entry_id' => $new->id]);

            return $new;
        });
    }

    public function reference(JournalEntry $entry): string
    {
        return $entry->year.'-'.str_pad((string) $entry->number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Run a check-then-book step while holding the owner's lock, so a double submit cannot pass the check twice.
     *
     * @param  callable(): JournalEntry  $book
     */
    private function locked(JournalEntry $entry, callable $book): JournalEntry
    {
        return DB::transaction(function () use ($entry, $book): JournalEntry {
            User::whereKey($entry->user_id)->lockForUpdate()->first();

            return $book();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(User $user, array $data, bool $sale): array
    {
        // Anything that is not text is left as it is, for the rules below to refuse.
        if (is_string($data['country'] ?? '')) {
            $data['country'] = strtoupper(trim($data['country'] ?? '')) ?: null;
        }

        if (is_string($data['vat_number'] ?? '')) {
            $data['vat_number'] = strtoupper(preg_replace('/[\s.\-]/', '', $data['vat_number'] ?? '')) ?: null;
        }

        $treatments = array_column($sale ? BtwTreatment::sales() : BtwTreatment::purchases(), 'value');
        $categories = $user->ledgerAccounts()
            ->where(fn ($query) => $sale ? $query->where('type', 'income') : $query->where('type', 'expense')->orWhere('code', '0100'))
            ->pluck('code')->all();
        $treatment = $data['treatment'] ?? null;
        $oss = $treatment === BtwTreatment::SaleOss->value;
        $euBusiness = $treatment === BtwTreatment::SaleEuBusiness->value;

        Validator::make($data, [
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'counterparty' => ['required', 'string', 'max:200'],
            'country' => [
                $oss || $euBusiness ? 'required' : 'nullable', 'string', 'size:2', 'alpha',
                ...($oss || $euBusiness ? [Rule::in(array_values(array_diff(self::EU_COUNTRIES, ['NL'])))] : []),
            ],
            'vat_number' => [$euBusiness ? 'required' : 'nullable', 'string', 'regex:/^[A-Z]{2}[A-Z0-9+*]{2,13}$/'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'treatment' => ['required', Rule::in($treatments)],
            'supply' => [$oss ? 'required' : 'nullable', Rule::in(array_keys(self::SUPPLIES))],
            'foreign_rate' => [$oss ? 'required' : 'nullable', 'integer', 'between:1,3000'],
            'amount' => ['required', 'integer', 'min:1'],
            'btw' => ['nullable', 'integer', 'min:0'],
            'rate' => ['nullable', Rule::in([21, 9])],
            'category' => ['required', Rule::in($categories)],
            'paid' => ['required', Rule::in([...array_keys(self::MONEY_ACCOUNTS), 'unpaid'])],
            'request_key' => ['nullable', 'string', 'max:64'],
        ])->validate();

        // The ICP list splits goods from services; services is the usual case.
        if ($euBusiness) {
            $data['supply'] ??= 'services';
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entry(array $data): array
    {
        $entry = array_intersect_key($data, array_flip([
            'date', 'description', 'counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'supply', 'request_key',
        ]));

        if ($data['treatment'] === BtwTreatment::SaleOss->value) {
            $entry['foreign_rate'] = (int) $data['foreign_rate'];
        }

        return $entry;
    }

    /** Half a cent rounds up. The rate is in hundredths of a percent. */
    private function btwOn(int $amount, int $rate): int
    {
        return intdiv($amount * $rate + 5000, 10000);
    }

    /** @return array{box?: string, box_role?: string, box_amount?: int} */
    private function box(?string $box, string $role, int $amount): array
    {
        return $box === null ? [] : ['box' => $box, 'box_role' => $role, 'box_amount' => $amount];
    }
}
