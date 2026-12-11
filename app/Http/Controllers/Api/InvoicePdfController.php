<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InvoiceController;
use App\Models\Invoice;
use App\Models\Scopes\OwnedByUserScope;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Serves the PDF behind a link made by the MCP invoice-pdf tool: the signature is the permission, and it works once. */
class InvoicePdfController extends Controller
{
    public function __invoke(Request $request, InvoiceController $invoices, int $user, int $invoice): Response
    {
        $owner = User::findOrFail($user);
        abort_unless($owner->hasRestrictedAccess(), 403);
        abort_unless(Cache::add('invoice-pdf:'.$request->query('nonce'), true, now()->addHour()), 410, 'This download link has already been used.');

        // There is no session here, so announce whose invoice this is the way the signed-in middleware does.
        app()->instance(OwnedByUserScope::KEY, $owner->id);
        $request->setUserResolver(fn () => $owner);
        $request->merge(['style' => $request->query('brand')]);

        try {
            return $invoices->pdf($request, Invoice::where('user_id', $owner->id)->findOrFail($invoice));
        } finally {
            app()->forgetInstance(OwnedByUserScope::KEY);
        }
    }
}
