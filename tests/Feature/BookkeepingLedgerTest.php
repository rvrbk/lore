<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Ledger;
use App\Services\Bookkeeping\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookkeepingLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        ChartOfAccounts::ensureFor($this->user);
    }

    /** @return array<string, array{string, int}> */
    public static function amounts(): array
    {
        return [
            'dutch grouped' => ['1.500,00', 150000],
            'point decimals' => ['1500.00', 150000],
            'euro sign' => ['€ 12', 1200],
            'one decimal' => ['12,5', 1250],
            'cents only' => ['0,05', 5],
            'millions' => ['1.234.567,89', 123456789],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amounts_are_read_as_cents(string $input, int $cents): void
    {
        $this->assertSame($cents, Money::parse($input));
    }

    /** @return array<string, array{string}> */
    public static function badAmounts(): array
    {
        return array_map(fn (string $input) => [$input], [
            'empty' => '', 'negative' => '-5', 'ambiguous thousands' => '1.500', 'three decimals' => '12,345',
            'words' => 'abc', 'english grouping' => '1,500.00', 'absurdly large' => '99999999999999999999',
        ]);
    }

    #[DataProvider('badAmounts')]
    public function test_unclear_amounts_are_refused(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::parse($input);
    }

    public function test_cents_are_shown_the_dutch_way(): void
    {
        $this->assertSame('1.234,05', Money::format(123405));
        $this->assertSame('-0,07', Money::format(-7));
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<array<string, mixed>>|null  $lines
     */
    private function book(array $entry = [], ?array $lines = null, ?User $user = null): JournalEntry
    {
        return app(Ledger::class)->post($user ?? $this->user, $entry + ['date' => '2026-12-01', 'description' => 'Deposit'], $lines ?? [
            ['account' => '1000', 'debit' => 100],
            ['account' => '0500', 'credit' => 100],
        ]);
    }

    /** @return array<string, array{list<array<string, mixed>>}> */
    public static function badLines(): array
    {
        return [
            'unbalanced' => [[['account' => '1000', 'debit' => 100], ['account' => '0500', 'credit' => 99]]],
            'one line' => [[['account' => '1000', 'debit' => 100]]],
            'both sides on a line' => [[['account' => '1000', 'debit' => 100, 'credit' => 100], ['account' => '0500', 'debit' => 100, 'credit' => 100]]],
            'zero line' => [[['account' => '1000', 'debit' => 0], ['account' => '0500', 'credit' => 0]]],
            'negative line' => [[['account' => '1000', 'debit' => -100], ['account' => '0500', 'credit' => -100]]],
            'unknown account' => [[['account' => '9999', 'debit' => 100], ['account' => '0500', 'credit' => 100]]],
        ];
    }

    #[DataProvider('badLines')]
    public function test_a_wrong_entry_is_refused_and_nothing_is_saved(array $lines): void
    {
        try {
            $this->book(lines: $lines);
            $this->fail('The entry was accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('journal_entries', 0);
            $this->assertDatabaseCount('journal_lines', 0);
        }
    }

    public function test_dates_before_the_start_are_refused(): void
    {
        $this->book(['date' => '2026-11-25']);
        $this->expectException(ValidationException::class);

        $this->book(['date' => '2026-11-24']);
    }

    public function test_numbers_run_per_user_per_year(): void
    {
        $other = User::factory()->create();
        ChartOfAccounts::ensureFor($other);

        $this->assertSame(1, $this->book()->number);
        $this->assertSame(2, $this->book()->number);
        $this->assertSame(1, $this->book(['date' => '2027-01-02'])->number);
        $this->assertSame(1, $this->book(user: $other)->number);
    }

    public function test_the_same_request_key_books_once(): void
    {
        $first = $this->book(['request_key' => 'form-1']);
        $second = $this->book(['request_key' => 'form-1']);

        $this->assertTrue($first->is($second));
        $this->assertSame(2, JournalLine::count());
    }

    public function test_an_account_with_lines_cannot_be_deleted(): void
    {
        $this->book();
        $this->expectException(QueryException::class);

        ChartOfAccounts::account($this->user, '1000')->delete();
    }

    public function test_another_users_account_cannot_be_posted_to(): void
    {
        $other = User::factory()->create();
        ChartOfAccounts::ensureFor($other);
        ChartOfAccounts::account($other, '1000')->replicate()->fill(['code' => '4999'])->save();
        $this->expectException(ValidationException::class);

        $this->book(lines: [['account' => '4999', 'debit' => 100], ['account' => '0500', 'credit' => 100]]);
    }
}
