<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\CompanyProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Update company details')]
#[Description('Change the user\'s business details. Only the fields given change. Use values the user gave or that are on an official document, never guessed ones. The OB number can only be entered in the web app.')]
#[IsDestructive]
class UpdateCompanyTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $request->merge(CompanyProfile::clean($request->all()));
        $data = $request->validate(Arr::except(CompanyProfile::rules(), 'ob_number'));

        $company = CompanyProfile::for($request->user())->fill($data);
        $company->save();

        return Response::json(Presenter::company($company));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $fields = Arr::except(CompanyProfile::rules(), 'ob_number');

        return array_map(fn () => $schema->string()->nullable(), $fields);
    }
}
