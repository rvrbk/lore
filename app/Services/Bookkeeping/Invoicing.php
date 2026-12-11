<?php

namespace App\Services\Bookkeeping;

use App\Models\Client;
use App\Models\CompanyProfile;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Hours\HoursLog;
use App\Support\PdfStyle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Drafts, issues and credits invoices. Issuing books the income, so the invoice and the books cannot differ. */
class Invoicing
{
    /** Company details a Dutch invoice cannot do without, and the IBAN to be paid on. */
    private const SELLER_REQUIRED = ['street', 'postal_code', 'city', 'kvk_number', 'btw_id', 'iban'];

    private const SELLER_FIELDS = [
        'trade_name', 'legal_name', 'street', 'postal_code', 'city', 'country', 'kvk_number', 'btw_id',
        'email', 'phone', 'website', 'account_holder', 'iban', 'bic',
    ];

    public function __construct(private Bookings $bookings, private HoursLog $hours, private Pdf $pdf, private ExchangeRates $rates) {}

    /** @param  array<string, mixed>  $data  invoice attributes; quantities in hundredths, prices and foreign_rate in hundredths */
    public function save(User $user, array $data, ?Invoice $invoice = null): Invoice
    {
        $valid = Validator::make($data, [
            'client_id' => ['required', 'integer'],
            'brand' => ['required', Rule::enum(PdfStyle::class)],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.config('bookkeeping.start_date')],
            'supplied_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'treatment' => ['required', Rule::in(array_column(BtwTreatment::sales(), 'value'))],
            'reverse_charged' => ['nullable', 'boolean'],
            'supply' => ['nullable', 'required_if:treatment,sale_oss', Rule::in(array_keys(Bookings::SUPPLIES))],
            'foreign_rate' => ['nullable', 'required_if:treatment,sale_oss', 'integer', 'between:1,3000'],
            'category' => ['required', Rule::in($user->ledgerAccounts()->where('type', 'income')->pluck('code')->all())],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'currency' => ['nullable', Rule::in(array_keys(Invoice::CURRENCIES))],
            'lines' => ['required', 'array', 'min:1', 'max:60'],
            'lines.*.description' => ['required', 'string', 'max:200'],
            'lines.*.quantity' => ['required', 'integer', 'between:1,100000000'],
            'lines.*.unit_price' => ['required', 'integer', 'between:0,1000000000'],
            'hours_until' => ['nullable', 'date_format:Y-m-d'],
            'hours_fingerprint' => ['nullable', 'string', 'size:64'],
        ], attributes: ['supplied_on' => 'supply date', 'due_on' => 'due date', 'lines.*.description' => 'line description'])->validate();

        $client = Client::where('workspace_id', $user->workspace_id)->find($valid['client_id']);

        if ($client === null) {
            $this->refuse('client_id', 'No such client.');
        }

        $valid['currency'] ??= Invoice::defaultCurrency($client->country);
        $valid = [...$valid, ...$this->exchangeRate($valid['currency'], Carbon::parse($valid['date']))];

        $valid['lines'] = array_values($valid['lines']);
        $valid['reverse_charged'] = $valid['treatment'] === BtwTreatment::SaleNlZero->value && ($valid['reverse_charged'] ?? false);
        $valid['foreign_rate'] = $valid['treatment'] === BtwTreatment::SaleOss->value ? $valid['foreign_rate'] : null;

        return $this->locked($user, function () use ($user, $valid, $invoice): Invoice {
            if ($invoice === null) {
                return Invoice::create($valid + ['user_id' => $user->id]);
            }

            $this->refuseIssued($invoice->refresh());
            $invoice->update($valid);

            return $invoice;
        });
    }

    public function delete(Invoice $invoice): void
    {
        $this->locked($invoice->user, function () use ($invoice): void {
            $this->refuseIssued($invoice->refresh());
            $invoice->delete();
        });
    }

    /**
     * What a draft takes over from a client's unbilled hours: one line per rate. Empty when there are none.
     *
     * @return array<string, mixed>
     */
    public function fromHours(Client $client, string $until): array
    {
        $entries = $this->hours->unbilled($client, $until);

        if ($entries->isEmpty()) {
            return [];
        }

        return [
            'client_id' => $client->id,
            'supplied_on' => $entries->last()->date->toDateString(),
            'hours_until' => $until,
            'hours_fingerprint' => $this->hours->fingerprint($entries),
            'lines' => $entries->groupBy('rate')->map(fn ($group, $rate): array => [
                'description' => 'Hours '.$group->first()->date->format('d-m-Y').' to '.$group->last()->date->format('d-m-Y'),
                'quantity' => intdiv((int) $group->sum('minutes') * 100 + 30, 60),
                'unit_price' => (int) $rate,
            ])->values()->all(),
        ];
    }

    /**
     * What still has to be filled in before this draft can be issued.
     *
     * @return list<string>
     */
    public function missing(Invoice $invoice): array
    {
        $company = CompanyProfile::for($invoice->user);
        $labels = array_merge(...array_values(CompanyProfile::SECTIONS));
        $missing = [];

        if (blank($company->trade_name) && blank($company->legal_name)) {
            $missing[] = 'Company: trade name or legal name';
        }

        foreach (self::SELLER_REQUIRED as $field) {
            if (blank($company->$field)) {
                $missing[] = 'Company: '.$labels[$field];
            }
        }

        $client = $invoice->client;

        foreach (['street' => 'street and number', 'city' => 'city', 'country' => 'country'] as $field => $label) {
            if (blank($client->$field)) {
                $missing[] = "Client: {$label}";
            }
        }

        if ($invoice->needsClientVatNumber() && blank($client->vat_number)) {
            $missing[] = 'Client: BTW number';
        }

        return $missing;
    }

    /** @return array{seller: array<string, ?string>, buyer: array<string, ?string>} the parties as the PDF prints them */
    public function parties(Invoice $invoice): array
    {
        if (! $invoice->isDraft()) {
            return ['seller' => $invoice->seller, 'buyer' => $invoice->buyer];
        }

        return [
            'seller' => CompanyProfile::for($invoice->user)->only(self::SELLER_FIELDS),
            'buyer' => $invoice->client->only(['name', 'street', 'postal_code', 'city', 'country', 'vat_number']),
        ];
    }

    /** Number the draft, book it as unpaid income, keep the parties as they are now and file the PDF with the entry. */
    public function issue(Invoice $invoice): Invoice
    {
        return $this->locked($invoice->user, function () use ($invoice): Invoice {
            $this->refuseIssued($invoice->refresh());

            if ($missing = $this->missing($invoice)) {
                $this->refuse('invoice', 'Fill in first: '.implode(', ', $missing).'.');
            }

            if ($invoice->net() < 1) {
                $this->refuse('invoice', 'The invoice total must be above zero.');
            }

            // The draft's rate may be older than the one that applies on the invoice date.
            $invoice->fill($this->exchangeRate($invoice->currency, $invoice->date));

            $user = $invoice->user;
            $client = $invoice->client;
            ChartOfAccounts::ensureFor($user);

            $book = fn (): JournalEntry => $this->bookings->income($user, [
                'date' => $invoice->date->toDateString(),
                'description' => Str::limit($invoice->lines[0]['description'], 197),
                'counterparty' => $client->name,
                'country' => $client->country,
                'vat_number' => $client->vat_number,
                'treatment' => $invoice->treatment,
                'supply' => $invoice->supply,
                'foreign_rate' => $invoice->foreign_rate,
                'amount' => $invoice->net(),
                'btw' => $invoice->vat(),
                'category' => $invoice->category,
                'paid' => 'unpaid',
            ]);

            $entry = $invoice->hours_fingerprint === null
                ? $book()
                : $this->hours->bill($user, $invoice->hours_fingerprint, $client, $invoice->hours_until->toDateString(), null, $book);

            $invoice->update($this->parties($invoice) + ['number' => $entry->invoice_number, 'journal_entry_id' => $entry->id, 'issued_at' => now()]);
            $this->file($invoice, $entry);

            return $invoice;
        });
    }

    /** Take an issued invoice back: reverse its booking and issue a credit note, dated today. */
    public function credit(Invoice $invoice): Invoice
    {
        return $this->locked($invoice->user, function () use ($invoice): Invoice {
            $invoice->refresh();

            if ($invoice->isDraft() || $invoice->isCreditNote() || $invoice->creditNote()->exists()) {
                $this->refuse('invoice', 'This invoice cannot be credited.');
            }

            if ($invoice->isPaid()) {
                $this->refuse('invoice', 'This invoice is paid. Delete the payment entry in Bookkeeping first.');
            }

            // The credit note comes first: it is what allows the invoice's entry to be reversed.
            $note = Invoice::create([
                ...$invoice->only(['user_id', 'client_id', 'brand', 'supplied_on', 'treatment', 'reverse_charged', 'supply', 'foreign_rate', 'category', 'reference', 'lines', 'currency', 'exchange_rate', 'exchange_rate_date', 'seller', 'buyer']),
                'number' => $this->bookings->nextInvoiceNumber($invoice->user, today()->year),
                'date' => today(),
                'due_on' => today(),
                'issued_at' => now(),
                'credits_id' => $invoice->id,
            ]);
            $reversal = $this->bookings->reverse($invoice->journalEntry, today()->toDateString());
            $note->update(['journal_entry_id' => $reversal->id]);
            $this->file($note, $reversal);

            return $note;
        });
    }

    /** @return array{string, string} the PDF and its file name */
    public function render(Invoice $invoice, PdfStyle $style): array
    {
        $output = $this->pdf->render('bookkeeping.pdf.invoice', ['invoice' => $invoice, 'style' => $style] + $this->parties($invoice), Pdf::brandFontOptions())->output();
        $name = ($invoice->isCreditNote() ? 'credit-note-' : 'invoice-').(Str::slug((string) $invoice->number) ?: 'draft-'.$invoice->id).'.pdf';

        return [$output, $name];
    }

    /** @return array{exchange_rate: ?int, exchange_rate_date: ?string} */
    private function exchangeRate(string $currency, Carbon $date): array
    {
        $found = $currency === 'EUR' ? null : $this->rates->onOrBefore($currency, $date->copy());

        return ['exchange_rate' => $found['rate'] ?? null, 'exchange_rate_date' => $found['date'] ?? null];
    }

    /** The invoice as issued is kept with its entry, like any receipt. */
    private function file(Invoice $invoice, JournalEntry $entry): void
    {
        [$output, $name] = $this->render($invoice, $invoice->brand);
        $path = 'bookkeeping/'.$invoice->user_id.'/'.Str::random(40).'.pdf';
        Storage::disk('receipts')->put($path, $output);
        $entry->attachments()->create(['path' => $path, 'original_name' => $name, 'sha256' => hash('sha256', $output)]);
    }

    private function refuseIssued(Invoice $invoice): void
    {
        if (! $invoice->isDraft()) {
            $this->refuse('invoice', 'An issued invoice cannot be changed. Credit it instead.');
        }
    }

    /**
     * The same owner lock bookkeeping and hours take.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T
     */
    private function locked(User $user, callable $step): mixed
    {
        return DB::transaction(function () use ($user, $step): mixed {
            User::whereKey($user->id)->lockForUpdate()->first();

            return $step();
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
