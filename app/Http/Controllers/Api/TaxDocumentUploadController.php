<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Bookkeeping\Receipts;
use App\Services\Bookkeeping\TaxDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Receives the file for an upload link made by the MCP add-tax-document tool. There is no session or token here: the
 * signature on the link, which names the owner, the kind, the year and the quarter and expires within minutes, is the
 * permission, and it works once.
 */
class TaxDocumentUploadController extends Controller
{
    public function __invoke(Request $request, TaxDocuments $documents, int $user): JsonResponse
    {
        $owner = User::findOrFail($user);
        abort_unless($owner->hasRestrictedAccess(), 403);

        // Checked before the link is used up, so a wrong file can be sent again.
        $period = validator($request->query(), TaxDocuments::periodRules())->validate();
        TaxDocuments::assertPeriod($period['kind'], (int) $period['quarter']);
        $request->validate(['file' => Receipts::rules()]);
        abort_unless(Cache::add('tax-document-upload:'.$request->query('nonce'), true, now()->addHour()), 410, 'This upload link has already been used.');

        $document = $documents->file($owner, $period['kind'], (int) $period['year'], (int) $period['quarter'], $request->file('file'));

        return response()->json(['filed' => $document->original_name, 'kind' => $document->kind, 'year' => $document->year, 'quarter' => $document->quarter]);
    }
}
