<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Scopes\OwnedByUserScope;
use App\Models\User;
use App\Services\Bookkeeping\Pdf;
use App\Services\Hours\HoursExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Serves the PDF behind a link made by the MCP hours-pdf tool: the signature is the permission, and it works once. */
class HoursPdfController extends Controller
{
    public function __invoke(Request $request, HoursExport $export, Pdf $pdf, int $user, int $year): Response
    {
        $owner = User::findOrFail($user);
        abort_unless($owner->hasRestrictedAccess(), 403);
        abort_unless(Cache::add('hours-pdf:'.$request->query('nonce'), true, now()->addHour()), 410, 'This download link has already been used.');

        // There is no session here, so announce whose hours these are the way the signed-in middleware does.
        app()->instance(OwnedByUserScope::KEY, $owner->id);

        try {
            return $pdf->download('hours.pdf', $export->pdfData($owner, $year), "hours-{$year}.pdf");
        } finally {
            app()->forgetInstance(OwnedByUserScope::KEY);
        }
    }
}
