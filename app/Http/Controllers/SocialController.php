<?php

namespace App\Http\Controllers;

use App\Models\LinkedInConnection;
use App\Models\SocialPost;
use App\Services\LinkedIn;
use App\Services\SocialInfographic;
use App\Services\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The queue of LinkedIn posts and the LinkedIn connection. */
class SocialController extends Controller
{
    private const STATE = 'linkedin-oauth-state';

    public function index(Request $request, LinkedIn $linkedIn, Telegram $telegram): View
    {
        return view('social.index', [
            'upcoming' => SocialPost::where('status', '!=', 'published')->orderBy('scheduled_at')->get(),
            'published' => SocialPost::where('status', 'published')->latest('published_at')->limit(30)->get(),
            'connection' => LinkedInConnection::first(),
            'configured' => $linkedIn->isConfigured(),
            'missingPages' => array_values(array_filter(SocialPost::PROJECTS, fn (string $project) => $linkedIn->pageFor($project) === null)),
            'canPreview' => $telegram->canMessage($request->user()),
        ]);
    }

    public function image(SocialPost $post, SocialInfographic $infographic): Response
    {
        return response($infographic->render($post), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$post->filename().'"',
        ]);
    }

    public function edit(SocialPost $post): View
    {
        return view('social.edit', ['post' => $post]);
    }

    public function update(Request $request, SocialPost $post): RedirectResponse
    {
        abort_unless($post->isEditable(), 409);

        $post->revise($request->validate([
            'body' => ['required', 'string', 'max:'.SocialPost::MAX_BODY],
            'scheduled_at' => ['required', 'date'],
        ]));

        return redirect()->route('social.index');
    }

    /** Holds a post, puts it back in the queue, or records that it was posted by hand. */
    public function status(Request $request, SocialPost $post): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['queued', 'held', 'published'])]])['status'];
        abort_if($post->status === 'published', 409);

        $post->update(match ($status) {
            'published' => ['status' => 'published', 'published_at' => now(), 'error' => null],
            'queued' => ['status' => 'queued', 'previewed_at' => null, 'error' => null],
            'held' => ['status' => 'held'],
        });

        return redirect()->route('social.index');
    }

    public function destroy(SocialPost $post): RedirectResponse
    {
        $post->delete();

        return redirect()->route('social.index');
    }

    public function connect(Request $request, LinkedIn $linkedIn): RedirectResponse
    {
        abort_unless($linkedIn->isConfigured(), 404);

        $state = Str::random(40);
        $request->session()->put(self::STATE, $state);

        return redirect()->away($linkedIn->consentUrl($state));
    }

    public function callback(Request $request, LinkedIn $linkedIn): RedirectResponse
    {
        if ($request->filled('error')) {
            $reason = Str::limit($request->string('error_description')->value() ?: $request->string('error')->value(), 200);
            Log::warning('LinkedIn refused the connection.', ['error' => $request->query('error'), 'description' => $reason]);

            return redirect()->route('social.index')->withErrors(['linkedin' => "LinkedIn was not connected. LinkedIn said: {$reason}"]);
        }

        $expected = $request->session()->pull(self::STATE);
        $code = $request->query('code');
        $valid = is_string($expected) && hash_equals($expected, (string) $request->query('state')) && is_string($code);

        $token = $valid ? $linkedIn->tokenFor($code) : null;
        if ($token === null) {
            return redirect()->route('social.index')->withErrors(['linkedin' => 'LinkedIn was not connected. Try again and allow Lore to post.']);
        }

        LinkedInConnection::updateOrCreate(['user_id' => $request->user()->id], [
            'access_token' => $token['access_token'],
            'expires_at' => now()->addSeconds($token['expires_in']),
            'needs_attention' => false,
        ]);

        return redirect()->route('social.index');
    }

    public function disconnect(): RedirectResponse
    {
        LinkedInConnection::query()->delete();

        return redirect()->route('social.index');
    }
}
