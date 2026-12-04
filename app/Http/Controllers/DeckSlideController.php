<?php

namespace App\Http\Controllers;

use App\Models\Deck;
use App\Models\DeckSlide;
use App\Support\Reorder;
use App\Support\SlideRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeckSlideController extends Controller
{
    public function store(Request $request, Deck $deck): RedirectResponse
    {
        $slide = $deck->slides()->create($this->validated($request) + ['position' => (int) $deck->slides()->max('position') + 1]);

        return $this->back($deck, $slide);
    }

    public function update(Request $request, Deck $deck, DeckSlide $slide): RedirectResponse
    {
        $slide->update($this->validated($request));

        return $this->back($deck, $slide);
    }

    public function destroy(Deck $deck, DeckSlide $slide): RedirectResponse
    {
        $slide->delete();

        return redirect()->route('decks.edit', $deck);
    }

    public function move(Request $request, Deck $deck, DeckSlide $slide): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];
        Reorder::move($deck->slides()->get(), $slide, $direction);

        return $this->back($deck, $slide);
    }

    private function back(Deck $deck, DeckSlide $slide): RedirectResponse
    {
        return redirect()->to(route('decks.edit', $deck)."#slide-{$slide->id}");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'layout' => ['required', Rule::in(SlideRenderer::LAYOUTS)],
            'ledger_entry_id' => ['nullable', 'exists:ledger_entries,id'],
            'body' => ['nullable', 'string'],
        ]) + ['ledger_entry_id' => null, 'body' => null];
    }
}
