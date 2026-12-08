<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Accounts;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Add a ledger account')]
#[Description('Add a bookkeeping account. An account cannot be removed again, so confirm with the user first.')]
#[IsDestructive]
class AddAccountTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, Accounts $accounts): Response
    {
        ChartOfAccounts::ensureFor($request->user());

        return Response::json($accounts->add($request->user(), $request->all())->only('code', 'name', 'type'));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('3 to 10 digits, not used yet.')->required(),
            'name' => $schema->string()->required(),
            'type' => $schema->string()->enum(array_keys(LedgerAccount::TYPES))->required(),
        ];
    }
}
