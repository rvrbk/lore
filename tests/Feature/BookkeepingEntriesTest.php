<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookkeepingEntriesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookings $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        ChartOfAccounts::ensureFor($this->user);
        $this->bookings = app(Bookings::class);
    }

    /** @param  array<string, mixed>  $data */
    private function income(array $data = []): JournalEntry
    {
        return $this->bookings->income($this->user, $data + [
            'date' => '2026-12-01', 'description' => 'Consulting', 'counterparty' => 'Client', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => 10000, 'category' => '8000', 'paid' => 'bank',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function expense(array $data = []): JournalEntry
    {
        return $this->bookings->expense($this->user, $data + [
            'date' => '2026-12-01', 'description' => 'Hosting', 'counterparty' => 'Supplier', 'country' => 'DE',
            'treatment' => 'purchase_eu', 'amount' => 10000, 'category' => '4000', 'paid' => 'unpaid',
        ]);
    }

    /** @return list<array{string, int, int, ?string, ?string, ?int}> */
    private function linesOf(JournalEntry $entry): array
    {
        return $entry->lines()->with('account')->get()
            ->map(fn (JournalLine $line) => [$line->account->code, $line->debit, $line->credit, $line->box, $line->box_role, $line->box_amount])
            ->all();
    }

    /** @return array<string, array{string, array<string, mixed>, list<array<int, mixed>>}> */
    public static function sales(): array
    {
        $taxed = fn (string $box, int $btw) => [
            ['1000', 10000 + $btw, 0, null, null, null],
            ['8000', 0, 10000, $box, 'base', 10000],
            ['1510', 0, $btw, $box, 'tax', $btw],
        ];
        $untaxed = fn (?string $box) => [
            ['1000', 10000, 0, null, null, null],
            ['8000', 0, 10000, $box, $box ? 'base' : null, $box ? 10000 : null],
        ];

        return [
            '21%' => ['sale_nl_21', [], $taxed('1a', 2100)],
            '9%' => ['sale_nl_9', [], $taxed('1b', 900)],
            'zero or reverse charged' => ['sale_nl_zero', [], $untaxed('1e')],
            'EU business' => ['sale_eu_business', ['country' => 'DE', 'vat_number' => 'DE123456789'], $untaxed('3b')],
            'goods outside the EU' => ['sale_export_goods', ['country' => 'US'], $untaxed('3a')],
            'untaxed' => ['sale_untaxed', ['country' => 'US'], $untaxed(null)],
            'one-stop shop' => ['sale_oss', ['country' => 'DE', 'supply' => 'digital', 'foreign_rate' => 1900], $taxed('OSS', 1900)],
        ];
    }

    #[DataProvider('sales')]
    public function test_each_sale_treatment_books_its_boxes(string $treatment, array $data, array $lines): void
    {
        $this->assertSame($lines, $this->linesOf($this->income(['treatment' => $treatment] + $data)));
    }

    /** @return array<string, array{string, string}> */
    public static function reverseCharges(): array
    {
        return ['domestic' => ['purchase_nl_reverse', '2a'], 'outside the EU' => ['purchase_non_eu', '4a'], 'EU' => ['purchase_eu', '4b']];
    }

    #[DataProvider('reverseCharges')]
    public function test_a_reverse_charged_purchase_owes_and_deducts_the_btw(string $treatment, string $box): void
    {
        $this->assertSame([
            ['4000', 10000, 0, $box, 'base', 10000],
            ['1600', 0, 10000, null, null, null],
            ['1500', 2100, 0, '5b', 'tax', 2100],
            ['1510', 0, 2100, $box, 'tax', 2100],
        ], $this->linesOf($this->expense(['treatment' => $treatment])));
    }

    public function test_a_dutch_purchase_deducts_the_btw_paid(): void
    {
        $this->assertSame([
            ['4000', 10000, 0, null, null, null],
            ['1500', 900, 0, '5b', 'tax', 900],
            ['1000', 0, 10900, null, null, null],
        ], $this->linesOf($this->expense(['treatment' => 'purchase_nl', 'rate' => 9, 'paid' => 'bank'])));
    }

    public function test_a_purchase_without_btw_only_books_the_cost(): void
    {
        $this->assertSame([
            ['4000', 10000, 0, null, null, null],
            ['0510', 0, 10000, null, null, null],
        ], $this->linesOf($this->expense(['treatment' => 'purchase_none', 'paid' => 'private'])));
    }

    public function test_btw_is_rounded_half_up_unless_the_invoice_amount_is_given(): void
    {
        $computed = $this->income(['amount' => 950]);
        $given = $this->income(['amount' => 950, 'btw' => 199]);

        $this->assertSame(200, $computed->lines->last()->credit);
        $this->assertSame(199, $given->lines->last()->credit);
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function refusals(): array
    {
        $oss = ['treatment' => 'sale_oss', 'country' => 'DE', 'supply' => 'digital', 'foreign_rate' => 1900];

        return [
            'EU business without VAT number' => ['income', ['treatment' => 'sale_eu_business', 'country' => 'DE'], 'vat_number'],
            'EU business in the Netherlands' => ['income', ['treatment' => 'sale_eu_business', 'country' => 'NL', 'vat_number' => 'NL000000000B01'], 'country'],
            'OSS in the Netherlands' => ['income', ['country' => 'NL'] + $oss, 'country'],
            'OSS outside the EU' => ['income', ['country' => 'US'] + $oss, 'country'],
            'OSS without a supply kind' => ['income', ['supply' => null] + $oss, 'supply'],
            'OSS without a rate' => ['income', ['foreign_rate' => null] + $oss, 'foreign_rate'],
            'a purchase treatment on a sale' => ['income', ['treatment' => 'purchase_nl'], 'treatment'],
            'a sale treatment on a purchase' => ['expense', ['treatment' => 'sale_nl_21'], 'treatment'],
            'nothing sold' => ['income', ['amount' => 0], 'amount'],
            'income booked as a cost' => ['income', ['category' => '4000'], 'category'],
            'a cost booked on the bank' => ['expense', ['category' => '1000'], 'category'],
            'an unknown way of paying' => ['expense', ['paid' => 'cash'], 'paid'],
            'not a date' => ['income', ['date' => '2026-13-01'], 'date'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_incomplete_or_contradicting_bookings_are_refused(string $kind, array $data, string $field): void
    {
        try {
            $this->{$kind}($data);
            $this->fail('The booking was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
            $this->assertDatabaseCount('journal_entries', 0);
        }
    }

    public function test_an_unpaid_sale_is_settled_once(): void
    {
        $sale = $this->income(['paid' => 'unpaid']);

        $payment = $this->bookings->settle($sale, '2026-12-10', 'bank');

        $this->assertSame([['1000', 12100, 0, null, null, null], ['1300', 0, 12100, null, null, null]], $this->linesOf($payment));
        $this->expectException(ValidationException::class);
        $this->bookings->settle($sale, '2026-12-11', 'bank');
    }

    public function test_an_unpaid_purchase_can_be_settled_from_private_money(): void
    {
        $payment = $this->bookings->settle($this->expense(), '2026-12-10', 'private');

        $this->assertSame([['1600', 10000, 0, null, null, null], ['0510', 0, 10000, null, null, null]], $this->linesOf($payment));
    }

    public function test_a_paid_entry_has_nothing_to_settle(): void
    {
        $this->expectException(ValidationException::class);

        $this->bookings->settle($this->income(), '2026-12-10', 'bank');
    }

    public function test_a_reversal_mirrors_the_entry_and_its_boxes(): void
    {
        $purchase = $this->expense(['request_key' => 'form-1']);

        $reversal = $this->bookings->reverse($purchase);

        $this->assertSame($purchase->id, $reversal->reverses_id);
        $this->assertSame('2026-12-01', $reversal->date->toDateString());
        $this->assertSame([
            ['4000', 0, 10000, '4b', 'base', -10000],
            ['1600', 10000, 0, null, null, null],
            ['1500', 0, 2100, '5b', 'tax', -2100],
            ['1510', 2100, 0, '4b', 'tax', -2100],
        ], $this->linesOf($reversal));
    }

    public function test_an_entry_is_reversed_only_once_and_a_reversal_not_at_all(): void
    {
        $purchase = $this->expense();
        $reversal = $this->bookings->reverse($purchase);

        foreach ([$purchase, $reversal] as $entry) {
            try {
                $this->bookings->reverse($entry);
                $this->fail('Reversed again.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('journal_entries', 2);
            }
        }
    }

    public function test_a_reversed_entry_cannot_be_settled(): void
    {
        $sale = $this->income(['paid' => 'unpaid']);
        $this->bookings->reverse($sale);
        $this->expectException(ValidationException::class);

        $this->bookings->settle($sale, '2026-12-10', 'bank');
    }

    public function test_the_payment_must_be_reversed_before_the_entry(): void
    {
        $sale = $this->income(['paid' => 'unpaid']);
        $payment = $this->bookings->settle($sale, '2026-12-10', 'bank');

        try {
            $this->bookings->reverse($sale);
            $this->fail('Reversed under a payment.');
        } catch (ValidationException) {
            $this->bookings->reverse($payment);
            $this->assertSame($sale->id, $this->bookings->reverse($sale)->reverses_id);
        }
    }

    public function test_sales_are_numbered_automatically_per_year(): void
    {
        $this->assertSame('2026-001', $this->income()->invoice_number);
        $this->assertSame('2026-002', $this->income()->invoice_number);
        $this->assertSame('2027-001', $this->income(['date' => '2027-01-04'])->invoice_number);
        $this->assertNull($this->expense()->invoice_number);
    }

    public function test_numbering_carries_on_from_the_number_you_typed(): void
    {
        $this->income(['invoice_number' => 'VB-0041']);

        $this->assertSame('VB-0042', $this->income()->invoice_number);
    }

    public function test_a_sales_invoice_number_is_used_once_until_the_sale_is_reversed(): void
    {
        $sale = $this->income(['invoice_number' => '2026-007']);

        try {
            $this->income(['invoice_number' => '2026-007']);
            $this->fail('Used twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invoice_number', $exception->errors());
        }

        $this->bookings->reverse($sale);
        $this->assertSame('2026-007', $this->income(['invoice_number' => '2026-007'])->invoice_number);
    }

    public function test_a_double_submit_of_a_numbered_sale_still_books_once(): void
    {
        $first = $this->income(['request_key' => 'k', 'invoice_number' => '2026-007']);

        $this->assertTrue($first->is($this->income(['request_key' => 'k', 'invoice_number' => '2026-007'])));
    }
}
