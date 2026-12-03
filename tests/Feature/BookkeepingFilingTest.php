<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\Reminder;
use App\Models\TaxPeriod;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\TaxCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookkeepingFilingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TaxCalendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        ChartOfAccounts::ensureFor($this->user);
        $this->calendar = app(TaxCalendar::class);
    }

    /** @param  array<string, mixed>  $data */
    private function income(array $data = []): JournalEntry
    {
        return app(Bookings::class)->income($this->user, $data + [
            'date' => '2026-12-01', 'description' => 'Consulting', 'counterparty' => 'Client', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => 10000, 'category' => '8000', 'paid' => 'bank',
        ]);
    }

    private function period(string $kind, int $year = 2026, int $quarter = 4): ?TaxPeriod
    {
        return TaxPeriod::where(['user_id' => $this->user->id, 'kind' => $kind, 'year' => $year, 'quarter' => $quarter])->first();
    }

    private function existingReminder(): Reminder
    {
        return Reminder::factory()->create([
            'user_id' => $this->user->id, 'title' => 'File quarterly BTW (VAT) return: Q4 2026 (due 31 Jan)', 'due_at' => '2027-01-24 09:00',
        ]);
    }

    public function test_an_existing_btw_reminder_is_linked_and_left_as_it_is(): void
    {
        $reminder = $this->existingReminder();

        $this->calendar->sync($this->user);

        $this->assertSame($reminder->id, $this->period('btw')->reminder_id);
        $this->assertSame('2027-01-24 09:00', $reminder->refresh()->due_at->format('Y-m-d H:i'));
        $this->assertSame(1, Reminder::where('title', 'like', '%Q4 2026%')->count());
    }

    public function test_someone_elses_reminder_is_not_linked(): void
    {
        $other = Reminder::factory()->create(['user_id' => User::factory(), 'title' => 'File quarterly BTW (VAT) return: Q4 2026 (due 31 Jan)']);

        $this->calendar->sync($this->user);

        $this->assertNotSame($other->id, $this->period('btw')->reminder_id);
    }

    public function test_missing_reminders_are_made_a_week_before_the_deadline(): void
    {
        $this->calendar->sync($this->user);

        $btw = $this->period('btw');
        $this->assertSame('2027-01-31', $btw->due_on->toDateString());
        $this->assertSame('2027-01-24 09:00', $btw->reminder->due_at->format('Y-m-d H:i'));
        $this->assertSame($this->user->id, $btw->reminder->user_id);
        $this->assertSame('2027-05-01', $this->period('income_tax', 2026, 0)->due_on->toDateString());
    }

    public function test_periods_reach_a_year_ahead_without_duplicates(): void
    {
        $this->calendar->sync($this->user);
        $this->calendar->sync($this->user);

        $this->assertSame(['2026-4', '2027-1', '2027-2', '2027-3', '2027-4'], TaxPeriod::where('kind', 'btw')->orderBy('year')->orderBy('quarter')->get()->map(fn (TaxPeriod $p) => $p->year.'-'.$p->quarter)->all());
        $this->assertSame(TaxPeriod::count(), Reminder::count());
        $this->assertSame(0, TaxPeriod::whereIn('kind', ['icp', 'oss'])->count());
    }

    public function test_a_deleted_or_completed_reminder_stays_that_way(): void
    {
        $this->calendar->sync($this->user);
        $this->period('btw')->reminder->delete();
        $this->period('btw', 2027, 1)->reminder->complete();
        $count = Reminder::count();

        $this->calendar->sync($this->user);

        $this->assertSame($count, Reminder::count());
        $this->assertNotNull($this->period('btw', 2027, 1)->reminder->completed_at);
    }

    public function test_the_first_eu_and_one_stop_shop_sales_add_their_own_periods(): void
    {
        $this->income(['treatment' => 'sale_eu_business', 'country' => 'DE', 'vat_number' => 'DE123456789']);
        $this->income(['treatment' => 'sale_oss', 'country' => 'DE', 'supply' => 'digital', 'foreign_rate' => 1900]);

        $this->assertSame('2027-01-31', $this->period('icp')->due_on->toDateString());
        $this->assertSame('2027-01-31', $this->period('oss')->due_on->toDateString());
        $this->assertNotNull($this->period('oss')->reminder);
    }

    public function test_the_daily_command_covers_admins_who_have_entries(): void
    {
        $this->income();
        ChartOfAccounts::ensureFor(User::factory()->create());
        JournalEntry::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->artisan('bookkeeping:periods')->assertSuccessful();

        $this->assertSame([$this->user->id], TaxPeriod::distinct()->pluck('user_id')->all());
    }

    public function test_filing_stores_the_figures_and_completes_the_reminder(): void
    {
        $this->income();
        $this->calendar->sync($this->user);
        $this->travelTo('2027-01-05');

        $this->calendar->markFiled($this->period('btw'));

        $period = $this->period('btw');
        $this->assertSame(21, $period->snapshot['boxes']['1a']['tax']);
        $this->assertNotNull($period->filed_at);
        $this->assertNotNull($period->reminder->completed_at);
        $this->expectException(ValidationException::class);
        $this->calendar->markFiled($period);
    }

    public function test_a_period_that_has_not_ended_cannot_be_filed(): void
    {
        $this->calendar->sync($this->user);
        $this->travelTo('2026-12-31 23:00');
        $this->expectException(ValidationException::class);

        $this->calendar->markFiled($this->period('btw'));
    }

    public function test_a_filed_quarter_takes_no_new_return_figures_and_reversals_move_to_today(): void
    {
        $sale = $this->income();
        $this->calendar->sync($this->user);
        $this->travelTo('2027-01-05 12:00');
        $this->calendar->markFiled($this->period('btw'));

        try {
            $this->income();
            $this->fail('Booked into a filed quarter.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('date', $exception->errors());
        }

        $this->assertNotNull($this->income(['treatment' => 'sale_untaxed', 'country' => 'US']));
        $this->assertSame('2027-01-05', app(Bookings::class)->reverse($sale)->date->toDateString());
    }

    public function test_completing_the_reminder_does_not_mark_anything_filed(): void
    {
        $this->calendar->sync($this->user);

        $this->period('btw')->reminder->complete();

        $this->assertNull($this->period('btw')->filed_at);
    }

    public function test_a_filed_income_tax_year_takes_no_entries_at_all(): void
    {
        $unpaid = $this->income(['paid' => 'unpaid']);
        $untaxed = $this->income(['treatment' => 'sale_untaxed', 'country' => 'US']);
        $this->calendar->sync($this->user);
        $this->travelTo('2027-03-01 12:00');
        $this->calendar->markFiled($this->period('income_tax', 2026, 0));

        foreach ([
            fn () => $this->income(['treatment' => 'sale_untaxed', 'country' => 'US']),
            fn () => app(Bookings::class)->settle($unpaid, '2026-12-15', 'bank'),
        ] as $change) {
            try {
                $change();
                $this->fail('Booked into a filed year.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('date', $exception->errors());
            }
        }

        $this->assertSame('2027-03-01', app(Bookings::class)->reverse($untaxed)->date->toDateString());
    }
}
