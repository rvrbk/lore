<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Ledger;
use App\Services\Bookkeeping\Money;
use App\Services\Bookkeeping\VatReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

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
        ]);

        $entries = JournalEntry::with('lines', 'reversal')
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

    public function create(Request $request, VatReturn $vatReturn, string $type): View
    {
        ChartOfAccounts::ensureFor($request->user());
        $original = $request->filled('from') ? JournalEntry::with('lines.account')->findOrFail($request->integer('from')) : null;

        return view('bookkeeping.form', [
            'type' => $type,
            'accounts' => LedgerAccount::orderBy('code')->get(),
            'values' => $original ? $this->valuesOf($original) : [],
            // A form refused because its key was used gets a new one, so booking again works.
            'requestKey' => session('errors')?->has('request_key') ? (string) Str::uuid() : old('request_key', (string) Str::uuid()),
            'nextInvoiceNumber' => $this->bookings->nextInvoiceNumber($request->user(), today()->year),
            'distanceSales' => $vatReturn->distanceSalesTotal($request->user(), today()->year),
            'rows' => max(self::JOURNAL_ROWS, $original?->lines->count() ?? 0),
        ]);
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $request->validate([
            'type' => ['required', 'in:income,expense,journal'],
            'request_key' => ['nullable', 'string', 'max:64'],
            'amount' => ['nullable', 'string', 'max:30'],
            'btw' => ['nullable', 'string', 'max:30'],
            'foreign_rate' => ['nullable', 'string', 'max:10'],
        ]);

        $entry = $request->input('type') === 'journal'
            ? $this->storeJournal($request, $ledger)
            : $this->bookings->{$request->input('type')}($request->user(), [
                ...$request->except('_token', 'type', 'amount', 'btw', 'foreign_rate'),
                'amount' => $this->cents($request->input('amount'), 'amount'),
                'btw' => $this->cents($request->input('btw'), 'btw'),
                'foreign_rate' => $this->cents($request->input('foreign_rate'), 'foreign_rate'),
            ]);

        return redirect()->route('bookkeeping.show', $entry);
    }

    public function show(JournalEntry $entry): View
    {
        $entry->load('lines.account', 'reversal', 'reverses', 'settles', 'settlements.reversal', 'attachments');

        return view('bookkeeping.show', [
            'entry' => $entry,
            'reference' => $this->bookings->reference($entry),
            'open' => $this->bookings->openAmount($entry),
        ]);
    }

    public function settle(Request $request, JournalEntry $entry): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'string'], 'paid' => ['required', 'string']]);

        $this->bookings->settle($entry, $data['date'], $data['paid']);

        return redirect()->route('bookkeeping.show', $entry);
    }

    /** Reverse the entry and offer a new one filled in with what it said. */
    public function reverse(JournalEntry $entry): RedirectResponse
    {
        $this->bookings->reverse($entry);

        $type = match (true) {
            $entry->settles_id !== null || $entry->treatment === null => 'journal',
            str_starts_with($entry->treatment, 'sale_') => 'income',
            default => 'expense',
        };

        // A reversed payment needs no replacement form: the entry it paid is open again.
        return $entry->settles_id !== null
            ? redirect()->route('bookkeeping.show', $entry->settles_id)
            : redirect()->route('bookkeeping.create', ['type' => $type, 'from' => $entry->id]);
    }

    private function storeJournal(Request $request, Ledger $ledger): JournalEntry
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'max:40'],
            'lines.*' => ['array'],
            'lines.*.account' => ['nullable', 'string', 'max:10'],
            'lines.*.debit' => ['nullable', 'string', 'max:30'],
            'lines.*.credit' => ['nullable', 'string', 'max:30'],
            'request_key' => ['nullable', 'string', 'max:64'],
        ]);

        $lines = collect($request->input('lines'))
            ->filter(fn (array $line) => filled($line['account'] ?? null) || filled($line['debit'] ?? null) || filled($line['credit'] ?? null))
            ->map(fn (array $line): array => [
                'account' => (string) ($line['account'] ?? ''),
                'debit' => $this->cents($line['debit'] ?? null, 'lines') ?? 0,
                'credit' => $this->cents($line['credit'] ?? null, 'lines') ?? 0,
            ])
            ->values()->all();

        return $ledger->post($request->user(), collect($data)->except('lines')->all(), $lines);
    }

    private function cents(?string $input, string $field): ?int
    {
        if (blank($input)) {
            return null;
        }

        try {
            return Money::parse($input);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    /**
     * What the form looked like that produced this entry.
     *
     * @return array<string, mixed>
     */
    private function valuesOf(JournalEntry $entry): array
    {
        $money = fn (int $cents): string => $cents === 0 ? '' : Money::format($cents);
        $line = fn (callable $matches): ?JournalLine => $entry->lines->first($matches);

        $values = $entry->only(['description', 'counterparty', 'country', 'vat_number', 'invoice_number', 'treatment', 'supply']) + [
            'date' => $entry->date->toDateString(),
            'foreign_rate' => $money((int) $entry->foreign_rate),
            'lines' => $entry->lines->map(fn (JournalLine $l) => ['account' => $l->account->code, 'debit' => $money($l->debit), 'credit' => $money($l->credit)])->all(),
        ];

        if ($entry->treatment === null) {
            return $values;
        }

        $sale = str_starts_with($entry->treatment, 'sale_');
        $category = $line(fn (JournalLine $l) => $sale ? $l->account->type === 'income' : ($l->debit > 0 && $l->account->code !== '1500'));
        $btw = $line(fn (JournalLine $l) => $l->account->code === ($sale ? '1510' : '1500'));
        $paid = $line(fn (JournalLine $l) => in_array($l->account->code, ['1000', '0510', '1300', '1600'], true));

        return $values + [
            'amount' => $money($sale ? (int) $category?->credit : (int) $category?->debit),
            'btw' => $money($sale ? (int) $btw?->credit : (int) $btw?->debit),
            'rate' => $category?->debit && $btw && abs($btw->debit * 100 - $category->debit * 9) < 100 ? 9 : 21,
            'category' => $category?->account->code,
            'paid' => match ($paid?->account->code) {
                '1000' => 'bank',
                '0510' => 'private',
                default => 'unpaid',
            },
        ];
    }

    private function monthSql(): string
    {
        return JournalEntry::query()->getConnection()->getDriverName() === 'pgsql' ? 'extract(month from date)' : "cast(strftime('%m', date) as integer)";
    }
}
