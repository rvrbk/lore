<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\LedgerAccount;
use App\Services\Bookkeeping\Accounts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Rename a ledger account')]
#[Description('Rename a bookkeeping account. Its code and type stay.')]
#[IsDestructive]
class RenameAccountTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, Accounts $accounts): Response
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $account = LedgerAccount::where('code', $data['code'])->first();

        return $account
            ? Response::json($accounts->rename($account, $request->get('name'))->only('code', 'name', 'type'))
            : Response::error('No account with that code.');
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->required(),
            'name' => $schema->string()->required(),
        ];
    }
}
