<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\CompanyProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get company details')]
#[Description('Get the user\'s business details: names, KVK number, BTW-id, address, contact and bank. The OB number is not included.')]
#[IsReadOnly]
class GetCompanyTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        return Response::json(Presenter::company(CompanyProfile::for($request->user())));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
