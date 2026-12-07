<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\EntryForm;
use App\Services\Bookkeeping\Money;
use App\Services\Bookkeeping\VatReturn;
use App\Services\Hours\Duration;
use App\Services\Hours\HoursLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookkeepingEntryController extends Controller
{
    private const JOURNAL_ROWS = 6;

    public function __construct(private Bookings $bookings) {}

    public function index(Request $request): View
    {
        ChartOfAccounts::ensureFor($request->user());
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2200'],
            'quarter' => ['nullable', 'integer', 'between:1,4'],
            'account' => ['nullable', 'string', 'max:10'],
            'party' => ['nullable', 'string', 'max:100'],
            'box' => ['nullable', 'string', 'max:3'],
            'reversed' => ['nullable', 'boolean'],
        ]);

        $entries = JournalEntry::with('lines', 'reversal')
            // Drilling into a box shows everything behind the figure.
            ->unless(($filters['reversed'] ?? false) || ($filters['box'] ?? null), fn (Builder $q) => $q->withoutDeleted())
            ->when($filters['year'] ?? null, fn (Builder $q, $year) => $q->where('year', $year))
            ->when($filters['quarter'] ?? null, fn (Builder $q, $quarter) => $q->whereRaw($this->monthSql().' between ? and ?', [$quarter * 3 - 2, $quarter * 3]))
            ->when($filters['account'] ?? null, fn (Builder $q, $code) => $q->whereHas('lines.account', fn (Builder $a) => $a->where('code', $code)))
            ->when($filters['box'] ?? null, fn (Builder $q, $box) => $q->whereHas('lines', fn (Builder $l) => $l->where('box', $box)))
            ->when($filters['party'] ?? null, fn (Builder $q, $party) => $q->whereLike('counterparty', '%'.$party.'%'))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('bookkeeping.index', [
            'entries' => $entries,
            'filters' => $filters,
            'accounts' => LedgerAccount::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request, EntryForm $form, VatReturn $vatReturn, string $type): View
    {
        ChartOfAccounts::ensureFor($request->user());
        $original = $request->filled('from') ? JournalEntry::findOrFail($request->integer('from')) : null;

        $hours = $type === 'income' && $request->filled('hours_client') ? $this->hoursToBill($request) : null;

        return $this->form($request, $vatReturn, $type, $hours['values'] ?? ($original ? $form->values($original) : []), null, $hours);
    }

    public function store(Request $request, EntryForm $form): RedirectResponse
    {
        $request->validate(['type' => ['required', 'in:income,expense,journal']]);

        $type = $request->input('type');
        $input = $this->input($request, $type);
        $book = fn () => $form->book($request->user(), $type, $input);

        if ($type === 'income' && $request->filled('hours_client')) {
            $billing = $request->validate([
                'hours_client' => ['required', 'integer'],
                'hours_until' => ['required', 'date_format:Y-m-d'],
                'hours_fingerprint' => ['required', 'string', 'size:64'],
            ]);
            $entry = app(HoursLog::class)->bill($request->user(), $billing['hours_fingerprint'], Client::findOrFail($billing['hours_client']), $billing['hours_until'], $input['request_key'] ?? null, $book);
        } else {
            $entry = $book();
        }

        return redirect()->route('bookkeeping.show', $entry);
    }

    public function edit(Request $request, EntryForm $form, VatReturn $vatReturn, JournalEntry $entry): View
    {
        abort_unless($this->editable($entry), 404);

        return $this->form($request, $vatReturn, $form->type($entry), $form->values($entry), $entry);
    }

    /** Saving an edit reverses the entry and books the new version. */
    public function update(Request $request, EntryForm $form, JournalEntry $entry): RedirectResponse
    {
        $type = $form->type($entry);
        $input = $this->input($request, $type);
        $new = $this->bookings->replace($entry, $input['request_key'] ?? null, fn () => $form->book($request->user(), $type, $input));

        return redirect()->route('bookkeeping.show', $new);
    }

    public function show(JournalEntry $entry): View
    {
        $entry->load('lines.account', 'reversal', 'reverses', 'settles', 'settlements.reversal', 'attachments');

        return view('bookkeeping.show', [
            'entry' => $entry,
            'reference' => $this->bookings->reference($entry),
            'open' => $this->bookings->openAmount($entry),
            'invoice' => Invoice::with('creditNote')->where('journal_entry_id', $entry->id)->first(),
        ]);
    }

    public function settle(Request $request, JournalEntry $entry): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'string'], 'paid' => ['required', 'string']]);

        $this->bookings->settle($entry, $data['date'], $data['paid']);

        return redirect()->route('bookkeeping.show', $entry);
    }

    /** Delete: the entry is reversed, and the pair is left out of the list. */
    public function reverse(JournalEntry $entry): RedirectResponse
    {
        $this->bookings->reverse($entry);

        return redirect()->route('bookkeeping.index');
    }

    private function editable(JournalEntry $entry): bool
    {
        return $entry->reverses_id === null && $entry->settles_id === null && ! $entry->reversal()->exists();
    }

    /**
     * The fields of the entry form, checked to be text before anything reads them.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request, string $type): array
    {
        $request->validate($type === 'journal' ? [
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'max:40'],
            'lines.*' => ['array'],
            'lines.*.account' => ['nullable', 'string', 'max:10'],
            'lines.*.debit' => ['nullable', 'string', 'max:30'],
            'lines.*.credit' => ['nullable', 'string', 'max:30'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ] : [
            'amount' => ['nullable', 'string', 'max:30'],
            'btw' => ['nullable', 'string', 'max:30'],
            'foreign_rate' => ['nullable', 'string', 'max:10'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ]);

        return $request->except('_token', 'type');
    }

    /**
     * The income form filled in from a client's unbilled hours.
     *
     * @return array{client: int, until: string, fingerprint: string, values: array<string, mixed>}
     */
    private function hoursToBill(Request $request): array
    {
        $data = $request->validate(['hours_client' => ['required', 'integer'], 'until' => ['required', 'date_format:Y-m-d']]);
        $client = Client::findOrFail($data['hours_client']);
        $hours = app(HoursLog::class);
        $entries = $hours->unbilled($client, $data['until']);

        // After booking, going back to the form (or a refused save) finds nothing left; saving it again is refused.
        $period = $entries->isEmpty() ? '' : $entries->first()->date->format('d-m-Y').' to '.Carbon::parse($data['until'])->format('d-m-Y').', '.Duration::format((int) $entries->sum('minutes'));

        return [
            'client' => $client->id,
            'until' => $data['until'],
            'fingerprint' => $hours->fingerprint($entries),
            'values' => [
                'description' => trim('Hours '.$period),
                'counterparty' => $client->name,
                'country' => $client->country ?? 'NL',
                'vat_number' => $client->vat_number,
                'amount' => $entries->isEmpty() ? '' : Money::format($hours->amount($entries)),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array{client: int, until: string, fingerprint: string}|null  $hours
     */
    private function form(Request $request, VatReturn $vatReturn, string $type, array $values, ?JournalEntry $editing, ?array $hours = null): View
    {
        return view('bookkeeping.form', [
            'type' => $type,
            'editing' => $editing,
            'hours' => $hours,
            'accounts' => LedgerAccount::orderBy('code')->get(),
            'values' => $values,
            // A form refused because its key was used gets a new one, so booking again works.
            'requestKey' => session('errors')?->has('request_key') ? (string) Str::uuid() : old('request_key', (string) Str::uuid()),
            'nextInvoiceNumber' => $this->bookings->nextInvoiceNumber($request->user(), today()->year),
            'distanceSales' => $vatReturn->distanceSalesTotal($request->user(), today()->year),
            'rows' => max(self::JOURNAL_ROWS, count($values['lines'] ?? [])),
        ]);
    }

    private function monthSql(): string
    {
        return JournalEntry::query()->getConnection()->getDriverName() === 'pgsql' ? 'extract(month from date)' : "cast(strftime('%m', date) as integer)";
    }
}
