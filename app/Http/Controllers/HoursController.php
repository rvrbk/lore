<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\TimeEntry;
use App\Services\Bookkeeping\Money;
use App\Services\Bookkeeping\Pdf;
use App\Services\Hours\Duration;
use App\Services\Hours\HoursExport;
use App\Services\Hours\HoursLog;
use App\Services\Hours\HoursReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class HoursController extends Controller
{
    public function __construct(private HoursLog $hours) {}

    public function index(Request $request, HoursReminder $reminder): View
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2200'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'client' => ['nullable', 'integer'],
            'state' => ['nullable', 'in:'.implode(',', array_keys(TimeEntry::STATES))],
        ]);
        $reminder->ensure($request->user());
        $year = (int) ($filters['year'] ?? today()->year);
        $from = sprintf('%d-%02d-01', $year, $filters['month'] ?? 1);
        $to = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $year, $filters['month'] ?? 12)));

        $entries = TimeEntry::with('client', 'journalEntry.reversal')
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->when($filters['client'] ?? null, fn (Builder $q, $id) => $q->where('client_id', $id))
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => match ($state) {
                'billed' => $q->billed(),
                'unbilled' => $q->unbilled(),
                default => $q->where('billable', false)->whereNot(fn (Builder $b) => $b->billed()),
            })
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(100)->withQueryString();

        return view('hours.index', [
            'entries' => $entries,
            'filters' => $filters,
            'year' => $year,
            'summary' => $this->hours->summary($request->user(), $year),
            'clients' => Client::orderBy('name')->get(),
            // A form refused because its key was used gets a new one, so saving again works.
            'requestKey' => session('errors')?->has('request_key') ? (string) Str::uuid() : old('request_key', (string) Str::uuid()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->hours->log($request->user(), $this->input($request) + ['request_key' => $request->input('request_key')]);

        return redirect()->route('hours.index');
    }

    public function edit(TimeEntry $timeEntry): View
    {
        abort_if($timeEntry->isBilled(), 404);

        return view('hours.edit', ['entry' => $timeEntry, 'clients' => Client::orderBy('name')->get()]);
    }

    public function update(Request $request, TimeEntry $timeEntry): RedirectResponse
    {
        $data = $this->input($request);

        // An empty rate means: the client's own. So does the old rate sent along when the client is changed.
        if ($data['rate'] === null || ($data['client_id'] != $timeEntry->client_id && $data['rate'] === $timeEntry->rate)) {
            unset($data['rate']);
        }

        $this->hours->update($timeEntry, $data);

        return redirect()->route('hours.index');
    }

    public function destroy(TimeEntry $timeEntry): RedirectResponse
    {
        $this->hours->delete($timeEntry);

        return redirect()->route('hours.index');
    }

    public function unmark(TimeEntry $timeEntry): RedirectResponse
    {
        $this->hours->unmarkBilled($timeEntry);

        return back();
    }

    /** A client's unbilled hours up to a day: on to an invoice or the income form, or marked as billed elsewhere. */
    public function bill(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer'],
            'until' => ['required', 'date_format:Y-m-d'],
            'action' => ['required', 'in:invoice,book,mark'],
        ]);
        $client = Client::findOrFail($data['client_id']);

        if ($data['action'] === 'invoice') {
            return redirect()->route('bookkeeping.invoices.create', ['hours_client' => $client->id, 'until' => $data['until']]);
        }

        if ($data['action'] === 'book') {
            return redirect()->route('bookkeeping.create', ['type' => 'income', 'hours_client' => $client->id, 'until' => $data['until']]);
        }

        $count = $this->hours->markBilled($client, $data['until']);

        return redirect()->route('hours.index')->with('status', "Marked {$count} entries as billed.");
    }

    public function csv(Request $request, HoursExport $export, int $year): Response
    {
        return response($export->csv($request->user(), $year), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"hours-{$year}.csv\"",
        ]);
    }

    public function pdf(Request $request, HoursExport $export, Pdf $pdf, int $year): Response
    {
        return $pdf->download('hours.pdf', $export->pdfData($request->user(), $year), "hours-{$year}.pdf");
    }

    /**
     * The typed fields, turned into minutes and cents.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'date' => ['required', 'string'],
            'time' => ['required', 'string', 'max:10'],
            'description' => ['required', 'string', 'max:200'],
            'client_id' => ['nullable', 'integer'],
            'billable' => ['nullable', 'boolean'],
            'rate' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $minutes = Duration::parse($data['time']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['time' => $exception->getMessage()]);
        }

        try {
            $rate = filled($data['rate'] ?? null) ? Money::parse($data['rate']) : null;
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['rate' => $exception->getMessage()]);
        }

        return [
            'date' => $data['date'],
            'minutes' => $minutes,
            'description' => $data['description'],
            'client_id' => $data['client_id'] ?? null,
            'billable' => $request->boolean('billable'),
            'rate' => $rate,
        ];
    }
}
