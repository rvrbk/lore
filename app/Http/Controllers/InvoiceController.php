<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Invoicing;
use App\Services\Bookkeeping\Money;
use App\Support\PdfStyle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class InvoiceController extends Controller
{
    public function __construct(private Invoicing $invoicing) {}

    public function index(): View
    {
        return view('bookkeeping.invoices.index', [
            'invoices' => Invoice::with('client', 'creditNote', 'journalEntry')->orderByDesc('date')->orderByDesc('id')->paginate(50),
        ]);
    }

    /** A new draft, empty or filled from a client's unbilled hours. */
    public function create(Request $request): View
    {
        $invoice = new Invoice([
            'brand' => Invoice::latest('id')->first()?->brand ?? PdfStyle::VerbeekUg,
            'date' => today(),
            'supplied_on' => today(),
            'due_on' => today()->addDays(14),
            'treatment' => 'sale_nl_21',
            'category' => '8000',
            'lines' => [],
            // Empty means: follow the client's country.
            'currency' => null,
        ]);

        if ($request->filled('hours_client')) {
            $data = $request->validate(['hours_client' => ['required', 'integer'], 'until' => ['required', 'date_format:Y-m-d']]);
            $invoice->fill($this->invoicing->fromHours(Client::findOrFail($data['hours_client']), $data['until']));
        }

        return $this->form($request, $invoice);
    }

    public function store(Request $request): RedirectResponse
    {
        $invoice = $this->invoicing->save($request->user(), $this->input($request));

        return redirect()->route('bookkeeping.invoices.show', $invoice);
    }

    public function edit(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->isDraft(), 404);

        return $this->form($request, $invoice);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->invoicing->save($request->user(), $this->input($request), $invoice);

        return redirect()->route('bookkeeping.invoices.show', $invoice);
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load('client', 'creditNote', 'credits', 'journalEntry');

        return view('bookkeeping.invoices.show', [
            'invoice' => $invoice,
            'missing' => $invoice->isDraft() ? $this->invoicing->missing($invoice) : [],
        ]);
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->invoicing->delete($invoice);

        return redirect()->route('bookkeeping.invoices.index');
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        [$output, $name] = $this->invoicing->render($invoice, $request->enum('style', PdfStyle::class) ?? $invoice->brand);

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function issue(Invoice $invoice): RedirectResponse
    {
        $this->invoicing->issue($invoice);

        return redirect()->route('bookkeeping.invoices.show', $invoice);
    }

    public function credit(Invoice $invoice): RedirectResponse
    {
        return redirect()->route('bookkeeping.invoices.show', $this->invoicing->credit($invoice));
    }

    public function paid(Request $request, Invoice $invoice, Bookings $bookings): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'string'], 'paid' => ['required', 'string']]);
        abort_if($invoice->journalEntry === null || $invoice->isCreditNote(), 404);

        $bookings->settle($invoice->journalEntry, $data['date'], $data['paid']);

        return redirect()->route('bookkeeping.invoices.show', $invoice);
    }

    private function form(Request $request, Invoice $invoice): View
    {
        ChartOfAccounts::ensureFor($request->user());

        return view('bookkeeping.invoices.form', [
            'invoice' => $invoice,
            'clients' => Client::where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $invoice->client_id))->orderBy('name')->get(),
            'categories' => LedgerAccount::where('type', 'income')->orderBy('code')->get(),
        ]);
    }

    /**
     * The typed fields, with quantities, prices and the foreign rate turned into hundredths.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:60'],
            'lines.*' => ['array'],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
            'lines.*.quantity' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:30'],
            'foreign_rate' => ['nullable', 'string', 'max:10'],
        ]);

        $lines = collect($data['lines'])
            ->filter(fn (array $line) => filled($line['description'] ?? null) || filled($line['unit_price'] ?? null))
            ->map(fn (array $line): array => [
                'description' => $line['description'] ?? null,
                'quantity' => $this->hundredths($line['quantity'] ?? '1'),
                'unit_price' => $this->hundredths($line['unit_price'] ?? null),
            ])
            ->values()->all();

        return [
            ...$request->only(['client_id', 'brand', 'date', 'supplied_on', 'due_on', 'treatment', 'supply', 'category', 'reference', 'notes', 'currency', 'hours_until', 'hours_fingerprint']),
            'reverse_charged' => $request->boolean('reverse_charged'),
            'foreign_rate' => $this->hundredths($data['foreign_rate'] ?? null),
            'lines' => $lines,
        ];
    }

    private function hundredths(?string $input): ?int
    {
        if (blank($input)) {
            return null;
        }

        try {
            return Money::parse($input);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['lines' => $exception->getMessage()]);
        }
    }
}
