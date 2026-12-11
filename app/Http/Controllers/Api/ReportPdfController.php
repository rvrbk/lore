<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\BookkeepingReportController;
use App\Http\Controllers\Controller;
use App\Models\Scopes\OwnedByUserScope;
use App\Models\User;
use App\Services\Bookkeeping\Pdf;
use App\Services\Bookkeeping\VatReturn;
use App\Services\Bookkeeping\YearReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Serves the PDF behind a link made by the MCP report-pdf tool. The signature on the link, which names the owner and
 * the period and expires within minutes, is the permission, and it works once.
 */
class ReportPdfController extends Controller
{
    public function __invoke(Request $request, BookkeepingReportController $reports, Pdf $pdf, int $user, string $report, int $year, ?int $quarter = null): Response
    {
        $owner = User::findOrFail($user);
        abort_unless($owner->hasRestrictedAccess(), 403);
        abort_unless(Cache::add('report-pdf:'.$request->query('nonce'), true, now()->addHour()), 410, 'This download link has already been used.');

        // There is no session here, so announce whose books these are the way the signed-in middleware does.
        app()->instance(OwnedByUserScope::KEY, $owner->id);
        $request->setUserResolver(fn () => $owner);

        try {
            return $report === 'btw'
                ? $reports->vatReturnPdf($request, app(VatReturn::class), $pdf, $year, (int) $quarter)
                : $reports->yearPdf($request, app(YearReport::class), $pdf, $year);
        } finally {
            app()->forgetInstance(OwnedByUserScope::KEY);
        }
    }
}
