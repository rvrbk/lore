<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanyProfile;
use App\Models\Invoice;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Invoicing;
use App\Support\PdfStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Invoicing $invoicing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07');
        Storage::fake('receipts');
        $this->user = User::factory()->create(['role' => 'admin']);
        ChartOfAccounts::ensureFor($this->user);
        CompanyProfile::factory()->create([
            'user_id' => $this->user->id, 'trade_name' => 'Acme', 'street' => 'Dorpsstraat 1', 'postal_code' => '1234 AB', 'city' => 'Utrecht',
            'kvk_number' => '12345678', 'btw_id' => 'NL123456789B01', 'iban' => 'NL91ABNA0417164300', 'ob_number' => '987654321B01',
        ]);
        $this->invoicing = app(Invoicing::class);
    }

    /** @param  array<string, mixed>  $attributes */
    private function draft(array $attributes = []): Invoice
    {
        return Invoice::factory()->create($attributes + ['user_id' => $this->user->id]);
    }

    public function test_issuing_numbers_the_invoice_books_unpaid_income_and_files_the_pdf(): void
    {
        $invoice = $this->invoicing->issue($this->draft());

        $this->assertSame('2026-001', $invoice->number);
        $this->assertSame(12100, $invoice->total());
        $this->assertSame(
            [['1300', 12100, 0], ['8000', 0, 10000], ['1510', 0, 2100]],
            $invoice->journalEntry->lines->map(fn ($line) => [$line->account->code, $line->debit, $line->credit])->all(),
        );
        $attachment = $invoice->journalEntry->attachments->sole();
        $this->assertSame('invoice-2026-001.pdf', $attachment->original_name);
        Storage::disk('receipts')->assertExists($attachment->path);
    }

    public function test_it_is_not_issued_while_mandatory_details_are_missing(): void
    {
        CompanyProfile::for($this->user)->update(['kvk_number' => null]);
        $invoice = $this->draft(['treatment' => 'sale_eu_business']);

        $this->assertSame(['Company: KVK number', 'Client: BTW number'], $this->invoicing->missing($invoice));
        $this->assertThrows(fn () => $this->invoicing->issue($invoice), ValidationException::class);
        $this->assertTrue($invoice->refresh()->isDraft());
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_an_issued_invoice_keeps_the_details_it_was_issued_with(): void
    {
        $invoice = $this->invoicing->issue($this->draft());
        CompanyProfile::for($this->user)->update(['city' => 'Elsewhere']);

        $this->assertSame('Utrecht', $this->invoicing->parties($invoice->refresh())['seller']['city']);
        $this->assertArrayNotHasKey('ob_number', $invoice->seller);
        $this->assertThrows(fn () => $this->invoicing->delete($invoice), ValidationException::class);
    }

    public function test_its_entry_cannot_be_reversed_from_bookkeeping(): void
    {
        $invoice = $this->invoicing->issue($this->draft());

        $this->assertThrows(fn () => app(Bookings::class)->reverse($invoice->journalEntry), ValidationException::class);
    }

    public function test_a_credit_note_reverses_the_booking_and_takes_the_next_number(): void
    {
        $invoice = $this->invoicing->issue($this->draft());

        $note = $this->invoicing->credit($invoice);

        $this->assertSame('2026-002', $note->number);
        $this->assertSame(-12100, $note->total());
        $this->assertSame($invoice->journal_entry_id, $note->journalEntry->reverses_id);
        $this->assertSame('2026-003', $this->invoicing->issue($this->draft())->number);
        $this->assertThrows(fn () => $this->invoicing->credit($invoice), ValidationException::class);
    }

    public function test_marking_paid_books_the_payment_and_blocks_crediting(): void
    {
        $invoice = $this->invoicing->issue($this->draft());

        $this->actingAs($this->user)->post(route('bookkeeping.invoices.paid', $invoice), ['date' => '2026-12-07', 'paid' => 'bank'])->assertRedirect();

        $this->assertSame('Paid', $invoice->refresh()->status());
        $this->assertThrows(fn () => $this->invoicing->credit($invoice), ValidationException::class);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_hours_go_onto_a_draft_and_are_billed_when_it_is_issued(): void
    {
        $client = Client::factory()->create(['user_id' => $this->user->id, 'rate' => 8000, 'street' => 'Weg 2', 'city' => 'Ede', 'country' => 'NL']);
        $hours = TimeEntry::factory()->create(['user_id' => $this->user->id, 'client_id' => $client->id, 'date' => '2026-12-01', 'minutes' => 90, 'rate' => 8000, 'billable' => true]);

        $form = $this->actingAs($this->user)->get(route('bookkeeping.invoices.create', ['hours_client' => $client->id, 'until' => '2026-12-07']))->assertOk();
        $draft = $form->viewData('invoice');

        $this->post(route('bookkeeping.invoices.store'), [
            'client_id' => $client->id, 'brand' => 'job-scout', 'date' => '2026-12-07', 'supplied_on' => '2026-12-01', 'due_on' => '2026-12-21',
            'treatment' => 'sale_nl_21', 'category' => '8000', 'hours_until' => '2026-12-07', 'hours_fingerprint' => $draft->hours_fingerprint,
            'lines' => [['description' => $draft->lines[0]['description'], 'quantity' => '1,50', 'unit_price' => '80,00'], ['description' => '', 'quantity' => '', 'unit_price' => '']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertSame(12000, $invoice->net());
        $this->assertSame('unbilled', $hours->refresh()->state());

        $this->post(route('bookkeeping.invoices.issue', $invoice))->assertSessionHasNoErrors();

        $this->assertSame($invoice->refresh()->journal_entry_id, $hours->refresh()->journal_entry_id);
    }

    public function test_the_pdf_downloads_in_every_brand(): void
    {
        $invoice = $this->invoicing->issue($this->draft());
        $this->actingAs($this->user);

        foreach (PdfStyle::cases() as $style) {
            $response = $this->get(route('bookkeeping.invoices.pdf', [$invoice, 'style' => $style->value]))
                ->assertOk()->assertDownload('invoice-2026-001.pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());

            if (getenv('PDF_OUT')) {
                file_put_contents(getenv('PDF_OUT')."/{$style->value}.pdf", $response->getContent());
            }
        }
    }

    public function test_a_new_invoice_is_due_two_weeks_from_today(): void
    {
        $this->actingAs($this->user)->get(route('bookkeeping.invoices.create'))
            ->assertOk()->assertSee('name="due_on" value="2026-12-21"', false);
    }

    public function test_the_screens_render_and_stay_with_their_owner(): void
    {
        $invoice = $this->draft();
        $this->actingAs($this->user);

        $this->get(route('bookkeeping.invoices.index'))->assertOk()->assertSee('Draft');
        $this->get(route('bookkeeping.invoices.show', $invoice))->assertOk()->assertSee('Export PDF');
        $this->get(route('bookkeeping.invoices.edit', $invoice))->assertOk()->assertSee('Consulting');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('bookkeeping.invoices.pdf', $invoice))->assertNotFound();
    }
}
