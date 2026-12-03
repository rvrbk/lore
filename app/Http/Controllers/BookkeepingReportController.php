<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\TaxPeriod;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Bookkeeping\Pdf;
use App\Services\Bookkeeping\TaxCalendar;
use App\Services\Bookkeeping\VatReturn;
use App\Services\Bookkeeping\YearExport;
use App\Services\Bookkeeping\YearReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BookkeepingReportController extends Controller
{
    public function __construct(private TaxCalendar $calendar) {}

    public function vatReturn(Request $request, VatReturn $vatReturn, int $year, int $quarter): View
    {
        return view('bookkeeping.return', $this->returnData($request, $vatReturn, $year, $quarter));
    }

    public function vatReturnPdf(Request $request, VatReturn $vatReturn, Pdf $pdf, int $year, int $quarter): Response
    {
        return $pdf->download('bookkeeping.pdf.return', $this->returnData($request, $vatReturn, $year, $quarter), "btw-{$year}-Q{$quarter}.pdf");
    }

    public function year(Request $request, YearReport $yearReport, int $year): View
    {
        return view('bookkeeping.year', $this->yearData($request, $yearReport, $year));
    }

    public function yearPdf(Request $request, YearReport $yearReport, Pdf $pdf, int $year): Response
    {
        return $pdf->download('bookkeeping.pdf.year', $this->yearData($request, $yearReport, $year), "year-{$year}.pdf");
    }

    /**
     * What the screen and the PDF of a quarter both show.
     *
     * @return array<string, mixed>
     */
    private function returnData(Request $request, VatReturn $vatReturn, int $year, int $quarter): array
    {
        abort_unless($this->calendar->covers($year, $quarter), 404);
        ChartOfAccounts::ensureFor($request->user());
        $this->calendar->ensure($request->user(), 'btw', $year, $quarter);

        $report = $vatReturn->for($request->user(), $year, $quarter);
        $periods = TaxPeriod::where('year', $year)->where('quarter', $quarter)->get()->keyBy('kind');

        // Once filed, show what was filed, not what the books say today.
        $btw = $periods['btw']->snapshot ?? $report;

        return [
            'year' => $year,
            'quarter' => $quarter,
            'btw' => $btw,
            'icp' => ($periods['icp'] ?? null)?->snapshot['icp'] ?? $report['icp'],
            'oss' => ($periods['oss'] ?? null)?->snapshot['oss'] ?? $report['oss'],
            'periods' => $periods,
            'distanceSales' => $vatReturn->distanceSalesTotal($request->user(), $year),
        ];
    }

    /**
     * What the screen and the PDF of a year both show.
     *
     * @return array<string, mixed>
     */
    private function yearData(Request $request, YearReport $yearReport, int $year): array
    {
        abort_unless($this->calendar->covers($year, 0), 404);
        ChartOfAccounts::ensureFor($request->user());
        $period = $this->calendar->ensure($request->user(), 'income_tax', $year, 0);
        $report = $period->snapshot ?? $yearReport->for($request->user(), $year);

        // A stored snapshot holds only the ids of the large costs.
        if ($period->snapshot !== null) {
            $report['large_equipment_costs'] = JournalEntry::whereKey($report['large_equipment_costs'])->get();
        }

        return ['year' => $year, 'report' => $report, 'period' => $period];
    }

    public function export(Request $request, YearExport $yearExport, int $year): BinaryFileResponse
    {
        abort_unless($this->calendar->covers($year, 0), 404);

        return response()->download($yearExport->zip($request->user(), $year), "bookkeeping-{$year}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    public function file(TaxPeriod $period): RedirectResponse
    {
        $this->calendar->markFiled($period);

        return back();
    }
}
