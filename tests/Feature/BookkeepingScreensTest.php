<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BookkeepingScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->create();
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
        $this->post(route('bookkeeping.reverse', $sale))->assertRedirect(route('bookkeeping.create', ['type' => 'income', 'from' => $sale->id]));
        $this->get(route('bookkeeping.create', ['type' => 'income', 'from' => $sale->id]))->assertSee('value="100,00"', false)->assertSee('Their secret job');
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
}
