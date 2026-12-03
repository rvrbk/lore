<?php

namespace App\Services\Bookkeeping;

use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The figures of one quarter, as plain data: the BTW return, the ICP list and the one-stop shop overview. */
class VatReturn
{
    /** @var array<string, array{label: string, base: bool, tax: bool}> each box of the return and which columns it has */
    public const BOXES = [
        '1a' => ['label' => 'Sales taxed at 21%', 'base' => true, 'tax' => true],
        '1b' => ['label' => 'Sales taxed at 9%', 'base' => true, 'tax' => true],
        '1e' => ['label' => 'Sales at 0% or not taxed with you', 'base' => true, 'tax' => false],
        '2a' => ['label' => 'BTW reverse charged to you', 'base' => true, 'tax' => true],
        '3a' => ['label' => 'Exports outside the EU', 'base' => true, 'tax' => false],
        '3b' => ['label' => 'Supplies to EU businesses', 'base' => true, 'tax' => false],
        '4a' => ['label' => 'From outside the EU', 'base' => true, 'tax' => true],
        '4b' => ['label' => 'From other EU countries', 'base' => true, 'tax' => true],
        '5b' => ['label' => 'Input BTW (voorbelasting)', 'base' => false, 'tax' => true],
    ];

    /** Above this many cents a year, digital and distance sales to EU individuals are taxed in their country. */
    public const DISTANCE_SALES_THRESHOLD = 1_000_000;

    /**
     * Box and total values are whole euros, rounded in the taxpayer's favour; one-stop shop values are cents.
     *
     * @return array{
     *     boxes: array<string, array{base: ?int, tax: ?int}>, due: int, deductible: int, total: int,
     *     icp: list<array{vat_number: string, country: string, goods: int, services: int}>,
     *     oss: list<array{country: string, rate: int, base: int, tax: int}>, partial: bool
     * }
     */
    public function for(User $user, int $year, int $quarter): array
    {
        [$from, $to] = self::range($year, $quarter);
        $lines = $this->lines($user, $from, $to)->whereNotNull('box')->with('entry')->get();
        $sum = fn (string $box, string $role): int => (int) $lines->where('box', $box)->where('box_role', $role)->sum('box_amount');
        $boxes = [];
        $due = 0;

        foreach (self::BOXES as $box => $columns) {
            $deductible = $box === '5b';
            $boxes[$box] = [
                'base' => $columns['base'] ? $this->roundDown($sum($box, 'base')) : null,
                'tax' => $columns['tax'] ? ($deductible ? $this->roundUp($sum($box, 'tax')) : $this->roundDown($sum($box, 'tax'))) : null,
            ];
            $due += $deductible ? 0 : (int) $boxes[$box]['tax'];
        }

        return [
            'boxes' => $boxes,
            'due' => $due,
            'deductible' => $boxes['5b']['tax'],
            'total' => $due - $boxes['5b']['tax'],
            'icp' => $this->icp($lines->where('box', '3b')),
            'oss' => $this->oss($lines->where('box', 'OSS')),
            'partial' => $from < config('bookkeeping.start_date'),
        ];
    }

    /** Cents of digital and distance sales to individuals in other EU countries in a calendar year. */
    public function distanceSalesTotal(User $user, int $year): int
    {
        return (int) JournalLine::where('box_role', 'base')
            ->whereHas('entry', fn (Builder $entry) => $entry->where('user_id', $user->id)
                ->where('year', $year)
                ->whereIn('treatment', ['sale_nl_21', 'sale_nl_9', 'sale_oss'])
                ->whereIn('supply', ['digital', 'goods'])
                ->whereIn('country', array_diff(Bookings::EU_COUNTRIES, ['NL']))
                ->whereNull('vat_number'))
            ->sum('box_amount');
    }

    /** @return array{string, string} first and last day of the quarter, Y-m-d */
    public static function range(int $year, int $quarter): array
    {
        $start = Carbon::create($year, $quarter * 3 - 2, 1);

        return [$start->toDateString(), $start->copy()->addMonths(2)->endOfMonth()->toDateString()];
    }

    /** @return Builder<JournalLine> */
    private function lines(User $user, string $from, string $to): Builder
    {
        return JournalLine::whereHas('entry', fn (Builder $entry) => $entry->where('user_id', $user->id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to));
    }

    /**
     * @param  Collection<int, JournalLine>  $lines
     * @return list<array{vat_number: string, country: string, goods: int, services: int}>
     */
    private function icp(Collection $lines): array
    {
        return $lines->groupBy(fn (JournalLine $line) => (string) $line->entry->vat_number)->sortKeys()
            ->map(fn (Collection $group, string $vatNumber): array => [
                'vat_number' => $vatNumber,
                'country' => (string) $group->first()->entry->country,
                'goods' => $this->roundDown((int) $group->filter(fn (JournalLine $line) => $line->entry->supply === 'goods')->sum('box_amount')),
                'services' => $this->roundDown((int) $group->filter(fn (JournalLine $line) => $line->entry->supply !== 'goods')->sum('box_amount')),
            ])
            ->filter(fn (array $row) => $row['goods'] !== 0 || $row['services'] !== 0)
            ->values()->all();
    }

    /**
     * @param  Collection<int, JournalLine>  $lines
     * @return list<array{country: string, rate: int, base: int, tax: int}>
     */
    private function oss(Collection $lines): array
    {
        return $lines->groupBy(fn (JournalLine $line) => $line->entry->country.'|'.$line->entry->foreign_rate)->sortKeys()
            ->map(fn (Collection $group): array => [
                'country' => (string) $group->first()->entry->country,
                'rate' => (int) $group->first()->entry->foreign_rate,
                'base' => (int) $group->where('box_role', 'base')->sum('box_amount'),
                'tax' => (int) $group->where('box_role', 'tax')->sum('box_amount'),
            ])
            ->filter(fn (array $row) => $row['base'] !== 0 || $row['tax'] !== 0)
            ->values()->all();
    }

    private function roundDown(int $cents): int
    {
        return intdiv($cents, 100) - ($cents % 100 < 0 ? 1 : 0);
    }

    private function roundUp(int $cents): int
    {
        return -$this->roundDown(-$cents);
    }
}
