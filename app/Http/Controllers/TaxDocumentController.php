<?php

namespace App\Http\Controllers;

use App\Models\TaxDocument;
use App\Models\TaxPeriod;
use App\Services\Bookkeeping\Receipts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxDocumentController extends Controller
{
    private const YEARLY = ['income_tax'];

    public function index(Request $request): View
    {
        $year = $request->integer('year') ?: today()->year;
        $years = TaxDocument::query()->distinct()->pluck('year')->push(today()->year, $year)->unique()->sortDesc()->values();

        return view('taxes.index', [
            'year' => $year,
            'years' => $years,
            'documents' => TaxDocument::where('year', $year)->orderBy('quarter')->orderBy('kind')->orderBy('id')->get()->groupBy('quarter'),
            'kinds' => TaxPeriod::KINDS,
            'yearlyKinds' => self::YEARLY,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(TaxPeriod::KINDS))],
            'year' => ['required', 'integer', 'between:2000,'.(today()->year + 1)],
            'quarter' => ['required', 'integer', 'between:0,4'],
            'file' => Receipts::rules(),
        ]);

        $isYearly = in_array($data['kind'], self::YEARLY, true);
        abort_if($isYearly !== ((int) $data['quarter'] === 0), 422, 'An income tax return belongs to a year, the other returns to a quarter.');

        $file = $request->file('file');
        $checksum = hash_file('sha256', $file->getRealPath());
        $same = ['kind' => $data['kind'], 'year' => $data['year'], 'quarter' => $data['quarter'], 'sha256' => $checksum];

        if (! TaxDocument::where($same)->exists()) {
            TaxDocument::create($same + [
                'path' => $file->storeAs('bookkeeping/taxes/'.$request->user()->id, Str::random(40).'.'.strtolower($file->getClientOriginalExtension()), 'receipts'),
                'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            ]);
        }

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
