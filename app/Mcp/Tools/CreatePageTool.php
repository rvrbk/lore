<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Models\Page;
use App\Models\Space;
use App\Models\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Title('Create a page')]
#[Description('Create a wiki page in a space. The body is Markdown; [[Title]] links to another page. A #word in the title or body is saved as a tag and removed from the text.')]
#[IsDestructive]
class CreatePageTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'space' => ['required', 'string', 'exists:spaces,slug'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string'],
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_ITEM],
            'tags.*' => ['string', 'max:50'],
            'private' => ['sometimes', 'boolean'],
        ]);
        $space = Space::where('slug', $data['space'])->first();
        if ($space === null) {
            return Response::error('No space with that slug.');
        }

        $parent = $request->validate([
            'parent_id' => ['nullable', Rule::exists('pages', 'id')->where('space_id', $space->id)],
        ])['parent_id'] ?? null;

        [$data, $tags] = Tag::liftHashtags($data, ['title', 'body'], $data['tags'] ?? null);

        $page = $space->pages()->make(['title' => $data['title'], 'body' => $data['body'] ?? '', 'parent_id' => $parent]);
        $page->is_private = $data['private'] ?? (bool) Page::find($parent)?->is_private;
        $page->created_by = $request->user()->id;
        $page->save();
        $page->revisions()->create(['title' => $page->title, 'body' => $page->body]);
        $page->syncTagNames($tags);

        return Response::json(Presenter::page($page->refresh(), withBody: true));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'space' => $schema->string()->description('Slug of the space, from list-spaces-tool.')->required(),
            'title' => $schema->string()->required(),
            'body' => $schema->string()->description('Markdown.'),
            'parent_id' => $schema->integer()->description('Id of a page in the same space to nest this one under.'),
            'tags' => $schema->array()->items($schema->string()),
            'private' => $schema->boolean()->description('Only the user can see the page. Defaults to the parent page\'s setting.'),
        ];
    }
}
