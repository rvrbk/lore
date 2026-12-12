<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialPost;
use App\Services\SocialInfographic;
use Illuminate\Http\Response;

/** Serves a post's infographic behind a short-lived signed link made by the MCP get-social-post tool. */
class SocialImageController extends Controller
{
    public function __invoke(SocialInfographic $infographic, int $post): Response
    {
        $post = SocialPost::withoutGlobalScopes()->findOrFail($post);

        return response($infographic->render($post), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$post->filename().'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
