<?php

namespace App\Http\Controllers;

use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Accounts;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LedgerAccountController extends Controller
{
    public function index(Request $request): View
    {
        ChartOfAccounts::ensureFor($request->user());

        return view('bookkeeping.accounts', ['accounts' => LedgerAccount::orderBy('code')->get()]);
    }

    public function store(Request $request, Accounts $accounts): RedirectResponse
    {
        $accounts->add($request->user(), $request->only('code', 'name', 'type'));

        return back();
    }

    public function rename(Request $request, Accounts $accounts, LedgerAccount $account): RedirectResponse
    {
        $accounts->rename($account, $request->input('name'));

        return back();
    }
}
