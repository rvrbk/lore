<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\VatReturn;
use App\Services\Bookkeeping\YearReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookkeepingReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        ChartOfAccounts::ensureFor($this->user);
    }

    /** @param  array<string, mixed>  $data */
    private function income(array $data = [], ?User $user = null): JournalEntry
    {
        return app(Bookings::class)->income($user ?? $this->user, $data + [
            'date' => '2026-12-01', 'description' => 'Consulting', 'counterparty' => 'Client', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => 10000, 'category' => '8000', 'paid' => 'bank',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function expense(array $data = []): JournalEntry
    {
        return app(Bookings::class)->expense($this->user, $data + [
            'date' => '2026-12-01', 'description' => 'Hosting', 'counterparty' => 'Supplier', 'country' => 'NL',
            'treatment' => 'purchase_nl', 'amount' => 10000, 'category' => '4000', 'paid' => 'bank',
        ]);
    }

    private function quarter(int $year = 2026, int $quarter = 4): array
    {
        return app(VatReturn::class)->for($this->user, $year, $quarter);
    }

    public function test_the_return_rounds_to_whole_euros_in_your_favour(): void
    {
        $this->income(['amount' => 10470, 'btw' => 2199]);
        $this->expense(['amount' => 10005, 'btw' => 2101]);

        $return = $this->quarter();

        $this->assertSame(['base' => 104, 'tax' => 21], $return['boxes']['1a']);
        $this->assertSame(['base' => null, 'tax' => 22], $return['boxes']['5b']);
        $this->assertSame([21, 22, -1], [$return['due'], $return['deductible'], $return['total']]);
    }

    public function test_negative_amounts_also_round_in_your_favour(): void
    {
        $bookings = app(Bookings::class);
        $bookings->reverse($this->income(['date' => '2026-12-31', 'btw' => 2150]), '2027-01-05');
        $bookings->reverse($this->expense(['date' => '2026-12-31', 'btw' => 2150]), '2027-01-05');

        $return = $this->quarter(2027, 1);

        $this->assertSame(-22, $return['boxes']['1a']['tax']);
        $this->assertSame(-21, $return['boxes']['5b']['tax']);
    }

    public function test_reverse_charges_are_both_owed_and_deducted(): void
    {
        $this->expense(['treatment' => 'purchase_eu', 'country' => 'IE']);

        $return = $this->quarter();

        $this->assertSame(['base' => 100, 'tax' => 21], $return['boxes']['4b']);
        $this->assertSame([21, 21, 0], [$return['due'], $return['deductible'], $return['total']]);
    }

    public function test_one_stop_shop_sales_stay_off_the_return_and_are_listed_per_country_and_rate(): void
    {
        $oss = ['treatment' => 'sale_oss', 'country' => 'DE', 'supply' => 'digital', 'foreign_rate' => 1900];
        $this->income($oss);
        $this->income($oss);

        $return = $this->quarter();

        $this->assertSame([['country' => 'DE', 'rate' => 1900, 'base' => 20000, 'tax' => 3800]], $return['oss']);
        $this->assertSame(0, $return['due']);
        $this->assertSame(0, array_sum(array_column($return['boxes'], 'base')));
    }

    public function test_eu_business_sales_are_listed_per_vat_number(): void
    {
        $eu = ['treatment' => 'sale_eu_business', 'country' => 'DE', 'vat_number' => 'DE123456789'];
        $this->income($eu);
        $this->income(['supply' => 'goods', 'amount' => 2500] + $eu);
        $this->income(['country' => 'BE', 'vat_number' => 'BE0123456789', 'amount' => 700] + $eu);

        $return = $this->quarter();

        $this->assertSame([
            ['vat_number' => 'BE0123456789', 'country' => 'BE', 'goods' => 0, 'services' => 7],
            ['vat_number' => 'DE123456789', 'country' => 'DE', 'goods' => 25, 'services' => 100],
        ], $return['icp']);
        $this->assertSame(132, $return['boxes']['3b']['base']);
    }

    public function test_a_quarter_only_holds_its_own_dates_and_its_own_user(): void
    {
        $other = User::factory()->create();
        ChartOfAccounts::ensureFor($other);
        $this->income(['date' => '2026-12-31']);
        $this->income(['date' => '2027-01-01', 'amount' => 20000]);
        $this->income(['amount' => 40000], $other);

        $this->assertSame(100, $this->quarter()['boxes']['1a']['base']);
        $this->assertSame(200, $this->quarter(2027, 1)['boxes']['1a']['base']);
    }

    public function test_periods_before_the_books_started_are_marked_partial(): void
    {
        $this->assertTrue($this->quarter()['partial']);
        $this->assertFalse($this->quarter(2027, 1)['partial']);
        $this->assertTrue(app(YearReport::class)->for($this->user, 2026)['partial']);
        $this->assertFalse(app(YearReport::class)->for($this->user, 2027)['partial']);
    }

    public function test_distance_sales_count_digital_and_goods_sales_to_eu_individuals(): void
    {
        $individual = ['country' => 'DE', 'supply' => 'digital'];
        $this->income(['amount' => 600000] + $individual);
        $this->income(['treatment' => 'sale_oss', 'foreign_rate' => 1900, 'amount' => 400001] + $individual);
        $this->income(['supply' => 'services'] + $individual);
        $this->income(['country' => 'NL', 'supply' => 'digital']);
        $this->income(['country' => 'US', 'supply' => 'digital']);
        $this->income(['vat_number' => 'DE123456789'] + $individual);

        $this->assertSame(1000001, app(VatReturn::class)->distanceSalesTotal($this->user, 2026));
    }

    public function test_the_year_report_has_a_balancing_balance_sheet_including_earlier_years(): void
    {
        $this->income();
        $this->expense(['amount' => 3000]);
        $this->income(['date' => '2027-02-01', 'amount' => 5000]);

        $report = app(YearReport::class)->for($this->user, 2027);

        $this->assertSame(5000, $report['profit']);
        $this->assertSame(12000, $report['result_to_date']);
        $this->assertSame([['code' => '8000', 'name' => 'Revenue', 'amount' => 5000]], $report['income']);
        $this->assertSame(
            array_sum(array_column($report['assets'], 'amount')),
            array_sum(array_column($report['liabilities'], 'amount')) + array_sum(array_column($report['equity'], 'amount')) + $report['result_to_date'],
        );
    }

    public function test_costs_large_enough_to_depreciate_are_pointed_out(): void
    {
        $large = $this->expense(['amount' => 45000]);
        $this->expense(['amount' => 44999]);
        $this->expense(['amount' => 90000, 'category' => '0100']);
        app(Bookings::class)->reverse($this->expense(['amount' => 80000]));

        $report = app(YearReport::class)->for($this->user, 2026);

        $this->assertSame([$large->id], $report['large_equipment_costs']->pluck('id')->all());
    }
}
