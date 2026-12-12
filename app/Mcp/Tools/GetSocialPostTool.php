<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\URL;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Get a social post')]
#[Description('Get one LinkedIn post with a download link for its infographic (PNG) that works for 10 minutes.')]
#[IsReadOnly]
class GetSocialPostTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $post = SocialPost::find($data['id']);

        if ($post === null) {
            return Response::error('No social post with that id.');
        }

        // Signed without the host, so it holds however the server is reached.
        $url = url(URL::temporarySignedRoute('api.social.image', now()->addMinutes(10), ['post' => $post->id], absolute: false));

        return Response::json(Presenter::socialPost($post) + ['download_url' => $url]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }
}
