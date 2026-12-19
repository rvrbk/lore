<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Upload;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('List uploads')]
#[Description('List or search the files in Uploads (files filed under a contact are not listed), newest first (at most 100), with the categories in use. The search does not look inside files.')]
#[IsReadOnly]
class ListUploadsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['query' => ['nullable', 'string', 'max:200'], 'category' => ['nullable', 'string'], 'tag' => ['nullable', 'string']]);

        $uploads = Upload::with('tags')->inLibrary()->matching($data['query'] ?? null)->withTag($data['tag'] ?? null)
            ->when($data['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->latest()->latest('id')->limit(100)->get();

        return Response::json([
            'categories' => Upload::categories(),
            'uploads' => $uploads->map(fn (Upload $upload) => Presenter::upload($upload))->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Matches title, description, filename, category and tags.'),
            'category' => $schema->string(),
            'tag' => $schema->string(),
        ];
    }
}
