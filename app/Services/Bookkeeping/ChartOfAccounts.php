<?php

namespace App\Services\Bookkeeping;

use App\Models\LedgerAccount;
use App\Models\User;

/** The accounts every set of books starts with. Bookings refer to them by code. */
class ChartOfAccounts
{
    /** @var array<int|string, array{string, string}> code => [name, type] */
    public const STARTER = [
        '0100' => ['Equipment', 'asset'],
        '0500' => ['Equity', 'equity'],
        '0510' => ['Private deposits and withdrawals', 'equity'],
        '1000' => ['Business bank account', 'asset'],
        '1300' => ['Debtors', 'asset'],
        '1500' => ['BTW deductible', 'asset'],
        '1510' => ['BTW owed', 'liability'],
        '1520' => ['BTW settlement', 'liability'],
        '1600' => ['Creditors', 'liability'],
        '8000' => ['Revenue', 'income'],
        '4000' => ['Software and hosting', 'expense'],
        '4100' => ['Office costs', 'expense'],
        '4200' => ['Travel', 'expense'],
        '4300' => ['Other costs', 'expense'],
    ];

    public static function ensureFor(User $user): void
    {
        foreach (self::STARTER as $code => [$name, $type]) {
            LedgerAccount::firstOrCreate(['user_id' => $user->id, 'code' => (string) $code], ['name' => $name, 'type' => $type]);
        }
    }

    public static function account(User $user, string $code): LedgerAccount
    {
        return LedgerAccount::where('user_id', $user->id)->where('code', $code)->firstOrFail();
    }
}
