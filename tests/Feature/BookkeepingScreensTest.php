<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\Reminder;
use App\Models\TaxPeriod;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookkeepingScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        ChartOfAccounts::ensureFor($this->user);
        $this->actingAs($this->user);
    }

    /** @return array<string, mixed> */
    private function incomeForm(array $data = []): array
    {
        return $data + [
            'type' => 'income', 'request_key' => 'form-1', 'date' => '2026-12-01', 'description' => 'Website work', 'counterparty' => 'Acme Example',
            'country' => 'NL', 'treatment' => 'sale_nl_21', 'amount' => '1.500,00', 'category' => '8000', 'paid' => 'unpaid',
        ];
    }

    private function sale(?User $user = null): JournalEntry
    {
        $user ??= $this->user;
        ChartOfAccounts::ensureFor($user);

        return app(Bookings::class)->income($user, [
            'date' => '2026-12-01', 'description' => 'Their secret job', 'counterparty' => 'Client', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => 10000, 'category' => '8000', 'paid' => 'unpaid',
        ]);
    }

    public function test_income_typed_the_dutch_way_is_booked(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([181500, 0, 0], JournalEntry::sole()->lines->pluck('debit')->all());
    }

    public function test_sending_the_same_form_twice_books_once(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm());
        $this->post(route('bookkeeping.store'), $this->incomeForm())->assertRedirect();

        $this->assertDatabaseCount('journal_entries', 1);
        $this->get(route('bookkeeping.create', 'income'))->assertOk()->assertSee('name="request_key"', false);
    }

    public function test_an_unclear_amount_comes_back_with_what_was_typed(): void
    {
        $this->from(route('bookkeeping.create', 'income'))
            ->post(route('bookkeeping.store'), $this->incomeForm(['amount' => '1.500']))
            ->assertRedirect(route('bookkeeping.create', 'income'))
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('journal_entries', 0);
        $this->get(route('bookkeeping.create', 'income'))->assertSee('value="1.500"', false)->assertSee('Acme Example');
    }

    public function test_expenses_and_journal_entries_can_be_booked(): void
    {
        $this->post(route('bookkeeping.store'), [
            'type' => 'expense', 'date' => '2026-12-01', 'description' => 'Hosting', 'counterparty' => 'Host Example', 'country' => 'DE',
            'treatment' => 'purchase_eu', 'amount' => '12', 'category' => '4000', 'paid' => 'bank',
        ])->assertSessionHasNoErrors();
        $this->post(route('bookkeeping.store'), [
            'type' => 'journal', 'date' => '2026-11-25', 'description' => 'Opening balance',
            'lines' => [['account' => '1000', 'debit' => '2.000,00', 'credit' => ''], ['account' => '0500', 'debit' => '', 'credit' => '2000'], ['account' => '', 'debit' => '', 'credit' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('journal_entries', 2);
        $this->assertDatabaseHas('journal_lines', ['credit' => 200000]);
    }

    public function test_the_list_shows_and_filters_entries(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm());

        $this->get(route('bookkeeping.index'))->assertOk()->assertSee('Website work')->assertSee('1.815,00');
        $this->get(route('bookkeeping.index', ['party' => 'acme', 'year' => 2026, 'quarter' => 4, 'account' => '8000']))->assertSee('Website work');
        $this->get(route('bookkeeping.index', ['quarter' => 1, 'year' => 2027]))->assertDontSee('Website work');
        $this->get(route('bookkeeping.index', ['account' => '4000']))->assertDontSee('Website work');
    }

    public function test_an_unpaid_entry_is_settled_and_corrected_from_its_page(): void
    {
        $sale = $this->sale();
        $this->get(route('bookkeeping.show', $sale))->assertOk()->assertSee('Mark as paid');

        $this->post(route('bookkeeping.settle', $sale), ['date' => '2026-12-02', 'paid' => 'bank'])->assertSessionHasNoErrors();
        $this->get(route('bookkeeping.show', $sale))->assertDontSee('Mark as paid');
        $this->post(route('bookkeeping.reverse', $sale))->assertSessionHasErrors('entry');

        $payment = $sale->settlements()->sole();
        $this->post(route('bookkeeping.reverse', $payment));
        $this->post(route('bookkeeping.reverse', $sale))->assertRedirect(route('bookkeeping.index'));
    }

    public function test_another_users_entry_does_not_exist_here(): void
    {
        $theirs = $this->sale(User::factory()->create());

        $this->get(route('bookkeeping.show', $theirs))->assertNotFound();
        $this->post(route('bookkeeping.settle', $theirs), ['date' => '2026-12-02', 'paid' => 'bank'])->assertNotFound();
        $this->post(route('bookkeeping.reverse', $theirs))->assertNotFound();
        $this->get(route('bookkeeping.create', ['type' => 'income', 'from' => $theirs->id]))->assertNotFound();
        $this->get(route('bookkeeping.index'))->assertDontSee('Their secret job');
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_nothing_booked_can_be_edited_or_deleted(): void
    {
        $changing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'bookkeeping'))
            ->flatMap(fn ($route) => array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE']));

        $this->assertSame([], $changing->values()->all());
    }

    public function test_signed_out_visitors_are_sent_to_login_and_the_menu_lists_bookkeeping(): void
    {
        $this->get(route('dashboard'))->assertSee('Bookkeeping');
        auth()->logout();

        $this->get(route('bookkeeping.index'))->assertRedirect(route('login'));
    }

    public function test_the_return_shows_each_box_linked_to_its_entries(): void
    {
        $this->sale();

        $this->get(route('bookkeeping.return', [2026, 4]))->assertOk()
            ->assertSee('1a')->assertSee(route('bookkeeping.index', ['year' => 2026, 'quarter' => 4, 'box' => '1a']))
            ->assertSee('only covers')->assertSee('suppletie');
        $this->get(route('bookkeeping.index', ['year' => 2026, 'quarter' => 4, 'box' => '1a']))->assertSee('Their secret job');
        $this->get(route('bookkeeping.index', ['year' => 2026, 'quarter' => 4, 'box' => '3b']))->assertDontSee('Their secret job');
    }

    public function test_the_return_lists_eu_and_one_stop_shop_sales_and_warns_over_the_threshold(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm(['request_key' => 'a', 'treatment' => 'sale_eu_business', 'country' => 'DE', 'vat_number' => 'DE123456789']));
        $this->get(route('bookkeeping.return', [2026, 4]))->assertSee('DE123456789')->assertDontSee('passed € 10.000');

        $this->post(route('bookkeeping.store'), $this->incomeForm(['request_key' => 'b', 'treatment' => 'sale_oss', 'country' => 'FR', 'supply' => 'digital', 'foreign_rate' => '20', 'amount' => '10.000,01']));

        $this->get(route('bookkeeping.return', [2026, 4]))->assertSee('FR')->assertSee('20,00%')->assertSee('passed € 10.000');
    }

    public function test_a_quarter_outside_the_books_does_not_exist(): void
    {
        $this->get(route('bookkeeping.return', [2026, 3]))->assertNotFound();
        $this->get(route('bookkeeping.return', [2031, 1]))->assertNotFound();
        $this->get(route('bookkeeping.year', 2025))->assertNotFound();
        $this->assertDatabaseCount('tax_periods', 0);
    }

    public function test_filing_keeps_the_figures_on_screen(): void
    {
        $this->sale();
        $this->get(route('bookkeeping.return', [2026, 4]));
        $this->travelTo('2027-01-05');
        $period = TaxPeriod::where('kind', 'btw')->sole();

        $this->post(route('bookkeeping.file', $period))->assertSessionHasNoErrors();

        $period->update(['snapshot' => ['total' => 777] + $period->refresh()->snapshot]);
        $this->get(route('bookkeeping.return', [2026, 4]))->assertSee('€ 777')->assertDontSee('Mark BTW return as filed');
    }

    public function test_another_users_period_cannot_be_filed(): void
    {
        $theirs = TaxPeriod::factory()->create(['user_id' => User::factory()]);
        $this->travelTo('2027-01-05');

        $this->post(route('bookkeeping.file', $theirs))->assertNotFound();
        $this->assertNull($theirs->refresh()->filed_at);
    }

    public function test_the_period_reminder_links_to_its_screen_once_and_keeps_its_notes(): void
    {
        $reminder = Reminder::factory()->create(['user_id' => $this->user->id, 'title' => 'File quarterly BTW (VAT) return: Q4 2026 (due 31 Jan)', 'notes' => 'Keep me.']);

        $this->get(route('bookkeeping.return', [2026, 4]));
        $this->get(route('bookkeeping.return', [2026, 4]));

        $this->assertSame("Keep me.\n".route('bookkeeping.return', [2026, 4]), $reminder->refresh()->notes);
    }

    public function test_the_year_page_shows_profit_balance_and_large_costs(): void
    {
        $this->post(route('bookkeeping.store'), [
            'type' => 'expense', 'date' => '2026-12-01', 'description' => 'New laptop', 'counterparty' => 'Shop Example', 'country' => 'NL',
            'treatment' => 'purchase_nl', 'amount' => '900', 'category' => '4100', 'paid' => 'bank',
        ]);

        $this->get(route('bookkeeping.year', 2026))->assertOk()->assertSee('-900,00')->assertSee('Balance sheet')->assertSee('New laptop')->assertSee('€ 450');
    }

    public function test_accounts_can_be_added_and_renamed(): void
    {
        $this->post(route('bookkeeping.accounts.store'), ['code' => '4400', 'name' => 'Phone', 'type' => 'expense'])->assertSessionHasNoErrors();
        $this->post(route('bookkeeping.accounts.store'), ['code' => '4400', 'name' => 'Again', 'type' => 'expense'])->assertSessionHasErrors('code');
        $bank = ChartOfAccounts::account($this->user, '1000');

        $this->post(route('bookkeeping.accounts.rename', $bank), ['name' => 'My bank', 'code' => '9', 'type' => 'income'])->assertSessionHasNoErrors();

        $this->assertSame(['1000', 'My bank', 'asset'], array_values($bank->refresh()->only('code', 'name', 'type')));
        $this->get(route('bookkeeping.accounts.index'))->assertSee('Phone')->assertSee('My bank');
    }

    public function test_another_users_account_cannot_be_renamed(): void
    {
        $other = User::factory()->create();
        ChartOfAccounts::ensureFor($other);

        $this->post(route('bookkeeping.accounts.rename', ChartOfAccounts::account($other, '1000')), ['name' => 'Mine now'])->assertNotFound();
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function malformedInput(): array
    {
        $journal = ['type' => 'journal', 'date' => '2026-12-01', 'description' => 'x'];

        return [
            'amount as a list' => ['store', ['amount' => ['1']]],
            'country as a list' => ['store', ['country' => ['NL']]],
            'BTW number as a list' => ['store', ['vat_number' => ['x']]],
            'journal line as text' => ['store', $journal + ['lines' => ['abc', 'def']]],
            'journal amount as a list' => ['store', $journal + ['lines' => [['account' => '1000', 'debit' => ['1']], ['account' => '0500', 'credit' => '1']]]],
            'payment date as a list' => ['settle', ['date' => ['x'], 'paid' => 'bank']],
        ];
    }

    #[DataProvider('malformedInput')]
    public function test_malformed_input_is_a_form_error_not_a_crash(string $action, array $data): void
    {
        $response = $action === 'settle'
            ? $this->post(route('bookkeeping.settle', $this->sale()), $data)
            : $this->post(route('bookkeeping.store'), $data + $this->incomeForm());

        $response->assertRedirect()->assertSessionHasErrors();
    }

    public function test_an_export_year_outside_the_books_does_not_exist(): void
    {
        $this->get(route('bookkeeping.export', 99999))->assertNotFound();
    }

    public function test_a_reused_form_with_other_content_is_not_silently_dropped(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm());

        $this->followingRedirects()->from(route('bookkeeping.create', 'income'))
            ->post(route('bookkeeping.store'), $this->incomeForm(['amount' => '99', 'description' => 'A second job']))
            ->assertSee('already booked as entry 2026-0001')
            ->assertSee('A second job')
            ->assertDontSee('value="form-1"', false);

        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_the_running_distance_sales_total_is_shown_before_the_threshold(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm(['country' => 'DE', 'supply' => 'digital', 'amount' => '2.500']))->assertSessionHasErrors('amount');
        $this->post(route('bookkeeping.store'), $this->incomeForm(['country' => 'DE', 'supply' => 'digital', 'amount' => '2500']));

        $this->get(route('bookkeeping.return', [2026, 4]))->assertSee('€ 2.500,00 of € 10.000')->assertDontSee('passed € 10.000');
        $this->get(route('bookkeeping.create', 'income'))->assertSee('€ 2.500,00 of € 10.000');
    }

    public function test_bookkeeping_is_for_admins_only(): void
    {
        $sale = $this->sale();
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="'.route('bookkeeping.index').'"', false);
        foreach (collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'bookkeeping.')) as $route) {
            $uri = '/'.str_replace(['{type}', '{year}', '{quarter}', '{entry}', '{period}', '{account}', '{attachment}'], ['income', '2026', '4', (string) $sale->id, '1', '1', '1'], $route->uri());
            $status = $this->call($route->methods()[0], $uri)->status();

            // Owner scoped records of someone else are already not found.
            $this->assertContains($status, [403, 404], $route->getName());
        }
        $this->get(route('bookkeeping.index'))->assertForbidden();
        $this->post(route('bookkeeping.store'), $this->incomeForm())->assertForbidden();
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_the_income_form_shows_the_next_invoice_number_and_carries_the_btw_rates(): void
    {
        $this->post(route('bookkeeping.store'), $this->incomeForm());

        $this->get(route('bookkeeping.create', 'income'))
            ->assertSee('placeholder="2026-002"', false)
            ->assertSee('data-btw-form', false)
            ->assertSee('value="sale_nl_9" data-btw-rate="9"', false);
    }

    public function test_the_return_and_year_report_download_as_pdf(): void
    {
        $this->sale();

        foreach (['btw-2026-Q4.pdf' => route('bookkeeping.return.pdf', [2026, 4]), 'year-2026.pdf' => route('bookkeeping.year.pdf', 2026)] as $name => $url) {
            $response = $this->get($url)->assertOk()->assertDownload($name)->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->get(route('bookkeeping.return', [2026, 4]))->assertSee(route('bookkeeping.return.pdf', [2026, 4]));
        $this->get(route('bookkeeping.year', 2026))->assertSee(route('bookkeeping.year.pdf', 2026));
    }

    public function test_the_pdf_of_a_filed_quarter_holds_the_figures_as_filed(): void
    {
        $this->sale();
        $this->get(route('bookkeeping.return', [2026, 4]));
        $this->travelTo('2027-01-05');
        $period = TaxPeriod::where('kind', 'btw')->sole();
        $this->post(route('bookkeeping.file', $period));
        $period->update(['snapshot' => ['total' => 777] + $period->refresh()->snapshot]);
        $total = null;
        View::composer('bookkeeping.pdf.return', function ($view) use (&$total) {
            $total = $view->getData()['btw']['total'];
        });

        $this->get(route('bookkeeping.return.pdf', [2026, 4]))->assertOk();

        $this->assertSame(777, $total);
    }

    public function test_there_is_no_pdf_of_a_period_outside_the_books(): void
    {
        $this->get(route('bookkeeping.return.pdf', [2026, 3]))->assertNotFound();
        $this->get(route('bookkeeping.year.pdf', 2025))->assertNotFound();
    }

    public function test_editing_replaces_the_entry_and_keeps_its_receipts(): void
    {
        Storage::fake('receipts');
        $sale = $this->sale();
        $sale->attachments()->create(['path' => 'bookkeeping/1/a.pdf', 'original_name' => 'invoice.pdf', 'sha256' => str_repeat('a', 64)]);
        $this->get(route('bookkeeping.edit', $sale))->assertOk()->assertSee('value="100,00"', false)->assertSee(route('bookkeeping.update', $sale));

        $form = $this->incomeForm(['description' => 'Fixed job', 'amount' => '200', 'invoice_number' => $sale->invoice_number, 'request_key' => 'edit-1']);
        $this->post(route('bookkeeping.update', $sale), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('bookkeeping.update', $sale), $form)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('journal_entries', 3);
        $new = JournalEntry::where('description', 'Fixed job')->sole();
        $this->assertSame(['invoice.pdf'], $new->attachments()->pluck('original_name')->all());
        $this->assertSame($sale->invoice_number, $new->invoice_number);
        $this->assertNotNull($sale->reversal()->first());
    }

    public function test_a_refused_edit_changes_nothing(): void
    {
        $sale = $this->sale();

        $this->post(route('bookkeeping.update', $sale), $this->incomeForm(['date' => '2026-01-01']))->assertSessionHasErrors('date');

        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_a_payment_cannot_be_edited_and_another_users_entry_cannot_be_reached(): void
    {
        $theirs = $this->sale(User::factory()->admin()->create());
        $payment = app(Bookings::class)->settle($this->sale(), '2026-12-02', 'bank');

        $this->get(route('bookkeeping.edit', $payment))->assertNotFound();
        $this->get(route('bookkeeping.edit', $theirs))->assertNotFound();
        $this->post(route('bookkeeping.update', $theirs), $this->incomeForm())->assertNotFound();
    }

    public function test_deleted_entries_are_hidden_unless_asked_for(): void
    {
        $sale = $this->sale();
        $this->get(route('bookkeeping.show', $sale))->assertSee('Edit')->assertSee('Delete');

        $this->post(route('bookkeeping.reverse', $sale));

        $this->get(route('bookkeeping.index'))->assertDontSee('Their secret job');
        $this->get(route('bookkeeping.index', ['reversed' => 1]))->assertSee('Their secret job');
    }

    public function test_a_reversal_in_another_period_stays_visible(): void
    {
        $sale = $this->sale();
        app(Bookings::class)->reverse($sale, '2027-01-05');

        $this->get(route('bookkeeping.index', ['year' => 2026]))->assertSee('Their secret job');
    }
}
