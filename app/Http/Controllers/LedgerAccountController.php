<?php

namespace App\Http\Controllers;

use App\Models\LedgerAccount;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LedgerAccountController extends Controller
{
    public function index(Request $request): View
    {
        ChartOfAccounts::ensureFor($request->user());

        return view('bookkeeping.accounts', ['accounts' => LedgerAccount::orderBy('code')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits_between:3,10', Rule::unique('ledger_accounts')->where('user_id', $request->user()->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(LedgerAccount::TYPES))],
        ]);

        LedgerAccount::create($data);

        return back();
    }

    /** Only the name changes: bookings and reports depend on the code and type. */
    public function rename(Request $request, LedgerAccount $account): RedirectResponse
    {
        $account->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return back();
    }
}
