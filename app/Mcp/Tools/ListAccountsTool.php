<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\ChartOfAccounts;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List ledger accounts')]
#[Description('List the bookkeeping accounts. Income and expense codes are the categories for create-income-tool and create-expense-tool.')]
#[IsReadOnly]
class ListAccountsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        ChartOfAccounts::ensureFor($request->user());

        return Response::json(['accounts' => LedgerAccount::orderBy('code')->get(['code', 'name', 'type'])->toArray()]);
    }
}
