<?php

namespace App\Http\Controllers;

use App\Models\TaxDocument;
use App\Models\TaxPeriod;
use App\Services\Bookkeeping\Receipts;
use App\Services\Bookkeeping\TaxDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $year = $request->integer('year') ?: today()->year;
        $years = TaxDocument::query()->distinct()->pluck('year')->push(today()->year, $year)->unique()->sortDesc()->values();

        return view('taxes.index', [
            'year' => $year,
            'years' => $years,
            'documents' => TaxDocument::where('year', $year)->orderBy('quarter')->orderBy('kind')->orderBy('id')->get()->groupBy('quarter'),
            'kinds' => TaxPeriod::KINDS,
            'yearlyKinds' => TaxDocuments::YEARLY,
        ]);
    }

    public function store(Request $request, TaxDocuments $documents): RedirectResponse
    {
        $data = $request->validate(TaxDocuments::periodRules() + ['file' => Receipts::rules()]);

        $documents->file($request->user(), $data['kind'], (int) $data['year'], (int) $data['quarter'], $request->file('file'));

        return redirect()->route('taxes.index', ['year' => $data['year']])->with('status', 'Filed.');
    }

    public function show(TaxDocument $document): StreamedResponse
    {
        return Storage::disk('receipts')->response($document->path, $document->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function destroy(TaxDocument $document): RedirectResponse
    {
        Storage::disk('receipts')->delete($document->path);
        $document->delete();

        return redirect()->route('taxes.index', ['year' => $document->year])->with('status', 'Removed.');
    }
}
