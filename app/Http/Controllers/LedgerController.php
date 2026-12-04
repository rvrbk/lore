<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Support\Reorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LedgerController extends Controller
{
    public function index(): View
    {
        return view('decks.ledger.index', ['entries' => LedgerEntry::orderBy('position')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('decks.ledger.form', ['entry' => new LedgerEntry]);
    }

    public function store(Request $request): RedirectResponse
    {
        LedgerEntry::create($this->validated($request) + ['position' => (int) LedgerEntry::max('position') + 1]);

        return redirect()->route('decks.ledger.index');
    }

    public function edit(LedgerEntry $entry): View
    {
        return view('decks.ledger.form', ['entry' => $entry]);
    }

    public function update(Request $request, LedgerEntry $entry): RedirectResponse
    {
        $entry->update($this->validated($request, $entry));

        return redirect()->route('decks.ledger.index');
    }

    public function destroy(LedgerEntry $entry): RedirectResponse
    {
        $decks = $entry->slides()->with('deck')->get()->pluck('deck.title')->unique();
        if ($decks->isNotEmpty()) {
            return redirect()->route('decks.ledger.index')->with('error', "“{$entry->title}” is still used by: {$decks->implode(', ')}.");
        }
        $entry->delete();

        return redirect()->route('decks.ledger.index');
    }

    public function move(Request $request, LedgerEntry $entry): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];
        Reorder::move(LedgerEntry::orderBy('position')->orderBy('id')->get(), $entry, $direction);

        return redirect()->route('decks.ledger.index');
    }

    /**
     * @return array{title: string, body: string}
     */
    private function validated(Request $request, ?LedgerEntry $entry = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200', Rule::unique('ledger_entries', 'title')->ignore($entry)],
            'body' => ['nullable', 'string'],
        ]);

        return ['title' => $data['title'], 'body' => $data['body'] ?? ''];
    }
}
