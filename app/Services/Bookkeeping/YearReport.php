<?php

namespace App\Services\Bookkeeping;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Profit and loss of one year and the balance sheet at its end. All amounts are cents. */
class YearReport
{
    /** Business assets from this many cents (excluding BTW) are depreciated instead of booked as a cost. */
    private const DEPRECIATION_THRESHOLD = 45000;

    /**
     * Nothing is closed at year end: `result_to_date` is every year's profit so far, shown next to equity.
     *
     * @return array{
     *     income: list<array{code: string, name: string, amount: int}>, expenses: list<array{code: string, name: string, amount: int}>,
     *     profit: int, assets: list<array{code: string, name: string, amount: int}>, liabilities: list<array{code: string, name: string, amount: int}>,
     *     equity: list<array{code: string, name: string, amount: int}>, result_to_date: int,
     *     large_equipment_costs: Collection<int, JournalEntry>, partial: bool
     * }
     */
    public function for(User $user, int $year): array
    {
        $accounts = LedgerAccount::where('user_id', $user->id)->orderBy('code')->get();
        $thisYear = $this->balances($user, "{$year}-01-01", "{$year}-12-31");
        $toDate = $this->balances($user, null, "{$year}-12-31");

        // Debit minus credit, flipped for the account types that grow on the credit side.
        $rows = fn (string $type, Collection $balances, int $sign): array => $accounts->where('type', $type)
            ->map(fn (LedgerAccount $account): array => ['code' => $account->code, 'name' => $account->name, 'amount' => $sign * (int) ($balances[$account->id] ?? 0)])
            ->filter(fn (array $row) => $row['amount'] !== 0)
            ->values()->all();
        $total = fn (array $list): int => array_sum(array_column($list, 'amount'));

        $income = $rows('income', $thisYear, -1);
        $expenses = $rows('expense', $thisYear, 1);

        return [
            'income' => $income,
            'expenses' => $expenses,
            'profit' => $total($income) - $total($expenses),
            'assets' => $rows('asset', $toDate, 1),
            'liabilities' => $rows('liability', $toDate, -1),
            'equity' => $rows('equity', $toDate, -1),
            'result_to_date' => $total($rows('income', $toDate, -1)) - $total($rows('expense', $toDate, 1)),
            'large_equipment_costs' => $this->largeCosts($user, $year),
            'partial' => "{$year}-01-01" < config('bookkeeping.start_date'),
        ];
    }

    /** @return Collection<int, int> account id => debit minus credit */
    private function balances(User $user, ?string $from, string $to): Collection
    {
        return JournalLine::whereHas('entry', fn (Builder $entry) => $entry->where('user_id', $user->id)
            ->when($from, fn (Builder $query) => $query->whereDate('date', '>=', $from))
            ->whereDate('date', '<=', $to))
            ->selectRaw('ledger_account_id, sum(debit) - sum(credit) as balance')
            ->groupBy('ledger_account_id')
            ->pluck('balance', 'ledger_account_id');
    }

    /**
     * Purchases booked as a cost that look like they should have been an asset.
     *
     * @return Collection<int, JournalEntry>
     */
    private function largeCosts(User $user, int $year): Collection
    {
        return JournalEntry::where('user_id', $user->id)
            ->where('year', $year)
            ->where('treatment', 'like', 'purchase_%')
            ->whereNull('reverses_id')
            ->doesntHave('reversal')
            ->whereHas('lines', fn (Builder $line) => $line->where('debit', '>=', self::DEPRECIATION_THRESHOLD)
                ->whereHas('account', fn (Builder $account) => $account->where('type', 'expense')))
            ->orderBy('date')
            ->get();
    }
}
