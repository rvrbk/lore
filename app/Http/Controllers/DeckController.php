<?php

namespace App\Http\Controllers;

use App\Models\Deck;
use App\Models\LedgerEntry;
use App\Services\Bookkeeping\Pdf;
use App\Services\Decks\PowerPoint;
use App\Support\PdfStyle;
use App\Support\SlideRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeckController extends Controller
{
    /** 16:9, in points: 1280x720 CSS pixels at dompdf's 96 dpi. */
    private const SLIDE_PAPER = [0, 0, 960, 540];

    public function index(): View
    {
        return view('decks.index', ['decks' => Deck::withCount('slides')->orderBy('title')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $deck = Deck::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('decks.edit', $deck);
    }

    public function edit(Deck $deck): View
    {
        return view('decks.edit', [
            'deck' => $deck,
            'slides' => $deck->slides,
            'entries' => LedgerEntry::orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, Deck $deck): RedirectResponse
    {
        $deck->update($this->validated($request));

        return redirect()->route('decks.edit', $deck);
    }

    public function destroy(Deck $deck): RedirectResponse
    {
        $deck->delete();

        return redirect()->route('decks.index');
    }

    public function duplicate(Request $request, Deck $deck): RedirectResponse
    {
        $copy = DB::transaction(function () use ($request, $deck) {
            $copy = Deck::create([
                'title' => Str::limit($deck->title, 190, '').' (copy)',
                'style' => $deck->style,
                'created_by' => $request->user()->id,
            ]);
            foreach ($deck->slides as $slide) {
                $copy->slides()->create($slide->only('position', 'layout', 'ledger_entry_id', 'body'));
            }

            return $copy;
        });

        return redirect()->route('decks.edit', $copy);
    }

    public function present(Deck $deck): View
    {
        return view('decks.present', ['deck' => $deck, 'style' => $deck->style, 'slides' => SlideRenderer::render($deck)]);
    }

    public function pdf(Deck $deck, Pdf $pdf): Response
    {
        return $pdf->download('decks.pdf', ['deck' => $deck, 'style' => $deck->style, 'slides' => SlideRenderer::render($deck)], (Str::slug($deck->title) ?: 'deck').'.pdf', Pdf::brandFontOptions(), self::SLIDE_PAPER);
    }

    public function powerPoint(Deck $deck, PowerPoint $powerPoint): BinaryFileResponse
    {
        return response()->download($powerPoint->build($deck), (Str::slug($deck->title) ?: 'deck').'.pptx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @return array{title: string, style: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'style' => ['required', Rule::enum(PdfStyle::class)],
        ]);
    }
}
