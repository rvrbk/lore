<?php

namespace App\Services\Bookkeeping;

use App\Models\Reminder;
use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What has to be filed and when, the reminders for it, and what filing locks. */
class TaxCalendar
{
    /** The kinds that cover a quarter. Filing any of them locks that quarter's return figures. */
    private const QUARTERLY = ['btw', 'icp', 'oss'];

    public function __construct(private VatReturn $vatReturn, private YearReport $yearReport) {}

    /** Whether the books can have anything to file for this year (and quarter, 0 for the whole year). */
    public function covers(int $year, int $quarter): bool
    {
        $start = Carbon::parse(config('bookkeeping.start_date'));
        $first = $quarter === 0 ? $start->copy()->startOfYear() : $start->copy()->firstOfQuarter();
        $day = Carbon::create($year, max(1, $quarter * 3 - 2), 1);

        return $day->gte($first) && $day->lte(today()->addYear());
    }

    /** BTW quarters and income tax years from the start of the books up to a year ahead. */
    public function sync(User $user): void
    {
        $start = Carbon::parse(config('bookkeeping.start_date'));

        for ($quarter = $start->copy()->firstOfQuarter(); $quarter->lte(today()->addYear()); $quarter->addQuarterNoOverflow()) {
            $this->ensure($user, 'btw', $quarter->year, $quarter->quarter);
        }

        for ($year = $start->year; $year <= today()->year; $year++) {
            $this->ensure($user, 'income_tax', $year, 0);
        }
    }

    /**
     * The period, created if needed. Its reminder is set up once: one the user later deletes or completes is left alone.
     */
    public function ensure(User $user, string $kind, int $year, int $quarter): TaxPeriod
    {
        $period = TaxPeriod::firstOrCreate(
            ['user_id' => $user->id, 'kind' => $kind, 'year' => $year, 'quarter' => $quarter],
            ['due_on' => $this->dueOn($kind, $year, $quarter)],
        );

        if ($period->reminded_at === null) {
            $reminder = $this->existingReminder($user, $period) ?? Reminder::create([
                'user_id' => $user->id,
                'title' => $this->title($period),
                'notes' => 'The figures are in Lore, under Bookkeeping.',
                'due_at' => $period->due_on->copy()->subWeek()->setTime(9, 0),
            ]);

            $reminder->update(['notes' => $this->withLink($reminder->notes, $period)]);
            $period->update(['reminder_id' => $reminder->id, 'reminded_at' => now()]);
        }

        return $period;
    }

    /** Record that the user filed this by hand: keep the figures as they were and complete the reminder. */
    public function markFiled(TaxPeriod $period): void
    {
        DB::transaction(function () use ($period): void {
            User::whereKey($period->user_id)->lockForUpdate()->first();
            $period->refresh();

            $ends = $period->quarter === 0 ? "{$period->year}-12-31" : VatReturn::range($period->year, $period->quarter)[1];
            $problem = match (true) {
                $period->filed_at !== null => 'This is already marked as filed.',
                today()->toDateString() <= $ends => 'This period has not ended yet.',
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['period' => $problem]);
            }

            $report = $period->quarter === 0
                ? $this->yearReport->for($period->user, $period->year)
                : $this->vatReturn->for($period->user, $period->year, $period->quarter);

            if (isset($report['large_equipment_costs'])) {
                $report['large_equipment_costs'] = $report['large_equipment_costs']->pluck('id')->all();
            }

            $period->update(['filed_at' => now(), 'snapshot' => $report]);

            if ($period->reminder?->completed_at === null) {
                $period->reminder?->complete();
            }
        });
    }

    /** Whether the income tax return of this date's year has been filed, which closes the year to every entry. */
    public function isYearLocked(User $user, string $date): bool
    {
        return TaxPeriod::where('user_id', $user->id)
            ->where('kind', 'income_tax')
            ->where('year', Carbon::parse($date)->year)
            ->whereNotNull('filed_at')
            ->exists();
    }

    /** Whether the quarter this date falls in has been filed. */
    public function isLocked(User $user, string $date): bool
    {
        $day = Carbon::parse($date);

        return TaxPeriod::where('user_id', $user->id)
            ->whereIn('kind', self::QUARTERLY)
            ->where('year', $day->year)
            ->where('quarter', $day->quarter)
            ->whereNotNull('filed_at')
            ->exists();
    }

    /** Quarterly returns are due at the end of the month after the quarter, income tax on 1 May of the next year. */
    private function dueOn(string $kind, int $year, int $quarter): string
    {
        return $kind === 'income_tax'
            ? ($year + 1).'-05-01'
            : Carbon::create($year, $quarter * 3 + 1, 1)->endOfMonth()->toDateString();
    }

    private function title(TaxPeriod $period): string
    {
        $what = match ($period->kind) {
            'btw' => "File quarterly BTW (VAT) return: Q{$period->quarter} {$period->year}",
            'icp' => "File ICP list (EU sales): Q{$period->quarter} {$period->year}",
            'oss' => "File one-stop shop (OSS) return: Q{$period->quarter} {$period->year}",
            'income_tax' => "File income tax return {$period->year}",
        };

        return $what.' (due '.$period->due_on->format('j M').')';
    }

    /** The reminder's notes, ending in a link to the screen with the figures. */
    private function withLink(?string $notes, TaxPeriod $period): string
    {
        $url = $period->kind === 'income_tax'
            ? route('bookkeeping.year', $period->year)
            : route('bookkeeping.return', [$period->year, $period->quarter]);

        return str_contains((string) $notes, $url) ? (string) $notes : ltrim($notes."\n".$url);
    }

    /** A BTW reminder the user made before the books existed. */
    private function existingReminder(User $user, TaxPeriod $period): ?Reminder
    {
        if ($period->kind !== 'btw') {
            return null;
        }

        return Reminder::where('user_id', $user->id)
            ->where('title', 'like', "File quarterly BTW (VAT) return: Q{$period->quarter} {$period->year}%")
            ->orderByRaw('completed_at is not null')
            ->orderBy('id')
            ->first();
    }
}
