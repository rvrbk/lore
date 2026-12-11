<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\Receipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Receives the file for an upload link made by the MCP attach-receipt tool. There is no session or token here: the
 * signature on the link, which names the entry and expires within minutes, is the permission, and it works once.
 */
class ReceiptUploadController extends Controller
{
    public function __invoke(Request $request, Receipts $receipts, Bookings $bookings, int $entry): JsonResponse
    {
        $booked = JournalEntry::with('user')->findOrFail($entry);
        abort_unless($booked->user->hasRestrictedAccess(), 403);

        // Checked before the link is used up, so a wrong file can be sent again.
        $request->validate(['file' => Receipts::rules()]);
        abort_unless(Cache::add('receipt-upload:'.$request->query('nonce'), true, now()->addHour()), 410, 'This upload link has already been used.');

        $attachment = $receipts->attach($booked, $request->file('file'));

        return response()->json(['entry' => $bookings->reference($booked), 'attached' => $attachment->original_name]);
    }
}
