<?php

namespace App\Mcp\Tools;

use App\Mcp\Presenter;
use App\Mcp\Tools\Concerns\AdminOnly;
use App\Models\SocialPost;
use App\Services\SocialSchedule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The LinkedIn posts: every unpublished one, the last 40 published (to avoid repeating a subject) and each project\'s next free day.')]
#[IsReadOnly]
class ListSocialPostsTool extends Tool
{
    use AdminOnly;

    public function handle(Request $request, SocialSchedule $schedule): Response
    {
        return Response::json([
            'next_free_slots' => collect(SocialPost::PROJECTS)->map(fn (int $day, string $project) => $schedule->nextSlot($project)->toIso8601String())->all(),
            'upcoming' => SocialPost::where('status', '!=', 'published')->orderBy('scheduled_at')->get()->map(fn (SocialPost $post) => Presenter::socialPost($post))->all(),
            'published' => SocialPost::where('status', 'published')->latest('published_at')->limit(40)->get()->map(fn (SocialPost $post) => Presenter::socialPost($post))->all(),
        ]);
    }
}
