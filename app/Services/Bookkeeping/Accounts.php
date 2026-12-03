<?php

namespace App\Services\Bookkeeping;

use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Adding and renaming accounts, with the same rules for the web and MCP. */
class Accounts
{
    /** @param  array<string, mixed>  $data  code, name, type */
    public function add(User $user, array $data): LedgerAccount
    {
        $valid = Validator::make($data, [
            'code' => ['required', 'digits_between:3,10', Rule::unique('ledger_accounts')->where('user_id', $user->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(LedgerAccount::TYPES))],
        ])->validate();

        return LedgerAccount::create($valid + ['user_id' => $user->id]);
    }

    /** Only the name changes: bookings and reports depend on the code and type. */
    public function rename(LedgerAccount $account, mixed $name): LedgerAccount
    {
        $account->update(Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:100']])->validate());

        return $account;
    }
}
