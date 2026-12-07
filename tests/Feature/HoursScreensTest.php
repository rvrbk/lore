<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\JournalEntry;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HoursScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        ChartOfAccounts::ensureFor($this->user);
        $this->actingAs($this->user);
        $this->client = Client::factory()->create(['name' => 'Acme Example', 'rate' => 8500]);
    }

    /** @return array<string, mixed> */
    private function hoursForm(array $data = []): array
    {
        return $data + ['date' => '2026-12-01', 'time' => '1,5', 'description' => 'API work', 'client_id' => $this->client->id, 'billable' => '1', 'request_key' => 'form-1'];
    }

    public function test_hours_are_logged_by_form_and_shown(): void
    {
        $this->post(route('hours.store'), $this->hoursForm())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([90, 8500, true], [TimeEntry::sole()->minutes, TimeEntry::sole()->rate, TimeEntry::sole()->billable]);
        $this->get(route('hours.index'))->assertOk()->assertSee('API work')->assertSee('1:30 of 1225')->assertSee('127,50');
        $this->get(route('hours.index', ['state' => 'billed']))->assertOk()->assertDontSee('API work');
        $this->get(route('hours.edit', TimeEntry::sole()))->assertOk();
        $this->get(route('clients.index'))->assertOk()->assertSee('Acme Example');
    }

    public function test_the_client_country_list_keeps_the_stored_code_selected(): void
    {
        $this->client->update(['country' => 'BE']);
        Client::factory()->create(['country' => 'XK']);

        $this->get(route('clients.index'))->assertOk()
            ->assertSee('<option value="BE" selected>Belgium</option>', false)
            ->assertSee('<option value="XK" selected>XK</option>', false);
    }

    public function test_an_unreadable_time_is_refused(): void
    {
        $this->post(route('hours.store'), $this->hoursForm(['time' => 'abc']))->assertSessionHasErrors('time');

        $this->assertSame(0, TimeEntry::count());
    }

    public function test_moving_hours_to_another_client_takes_that_clients_rate(): void
    {
        $this->post(route('hours.store'), $this->hoursForm());
        $other = Client::factory()->create(['rate' => 12000]);

        // The edit form sends back the rate it was filled with.
        $this->put(route('hours.update', TimeEntry::sole()), $this->hoursForm(['client_id' => $other->id, 'rate' => '85,00']))->assertSessionHasNoErrors();

        $this->assertSame(12000, TimeEntry::sole()->rate);
    }

    public function test_unbilled_hours_prefill_the_income_form_and_booking_marks_them_billed_once(): void
    {
        $this->post(route('hours.store'), $this->hoursForm());
        $query = ['type' => 'income', 'hours_client' => $this->client->id, 'until' => '2026-12-03'];
        $this->post(route('hours.bill'), ['client_id' => $this->client->id, 'until' => '2026-12-03', 'action' => 'book'])
            ->assertRedirect(route('bookkeeping.create', $query));

        $page = $this->get(route('bookkeeping.create', $query))->assertOk()->assertSee('value="127,50"', false)->assertSee('value="Acme Example"', false);
        preg_match('/name="hours_fingerprint" value="(\w+)"/', $page->getContent(), $found);

        $form = [
            'type' => 'income', 'request_key' => 'bill-1', 'date' => '2026-12-03', 'description' => 'Hours', 'counterparty' => 'Acme Example',
            'country' => 'NL', 'treatment' => 'sale_nl_21', 'amount' => '127,50', 'category' => '8000', 'paid' => 'unpaid',
            'hours_client' => $this->client->id, 'hours_until' => '2026-12-03', 'hours_fingerprint' => $found[1],
        ];
        $this->post(route('bookkeeping.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('bookkeeping.store'), $form)->assertSessionHasNoErrors();

        $this->assertSame(1, JournalEntry::count());
        $this->assertSame(JournalEntry::sole()->id, TimeEntry::sole()->journal_entry_id);
        $this->get(route('hours.index'))->assertOk()->assertSee(route('bookkeeping.show', JournalEntry::sole()), false);
    }

    public function test_another_users_hours_and_clients_cannot_be_reached(): void
    {
        $other = User::factory()->admin()->create();
        $theirs = Client::factory()->create(['user_id' => $other->id]);
        $time = TimeEntry::factory()->create(['user_id' => $other->id, 'description' => 'Their secret job']);

        $this->get(route('hours.edit', $time->id))->assertNotFound();
        $this->delete(route('hours.destroy', $time->id))->assertNotFound();
        $this->post(route('hours.bill'), ['client_id' => $theirs->id, 'until' => '2026-12-03', 'action' => 'mark'])->assertNotFound();
        $this->post(route('hours.store'), $this->hoursForm(['client_id' => $theirs->id]))->assertSessionHasErrors('client_id');
        $this->get(route('hours.index'))->assertDontSee('Their secret job');
    }

    public function test_hours_are_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('hours.index'))->assertForbidden();
        $this->get(route('hours.csv', 2026))->assertForbidden();
    }

    public function test_the_year_downloads_as_csv_without_formulas_and_as_pdf(): void
    {
        $this->post(route('hours.store'), $this->hoursForm(['description' => '=HYPERLINK(1)']));

        $this->get(route('hours.csv', 2026))->assertOk()->assertSee("2026-12-01;1:30;\"Acme Example\";'=HYPERLINK(1)", false)->assertSee('total;1:30', false);
        $this->get(route('hours.pdf', 2026))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
