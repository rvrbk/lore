<x-layouts.app title="Social posts">
    @php($button = 'rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800')
    <h1 class="text-2xl font-semibold">Social posts</h1>
    <p class="mt-1 text-sm text-zinc-400">LinkedIn: one post a day about Crowded Airport, verbeek.ug and Job Scout. Ask Claude to queue new ones.</p>

    <div class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3 text-sm">
        @error('linkedin')<p class="mb-2 text-red-400">{{ $message }}</p>@enderror
        @if(! $canPreview)<p class="mb-2 text-red-400">Nothing goes out until you <a href="{{ route('settings.telegram') }}" class="underline">connect Telegram</a>: every post is previewed there first.</p>@endif
        @if(! $configured)
            <p>No LinkedIn app is set up, so due posts are sent to your Telegram for you to post by hand.</p>
        @else
            <div class="flex flex-wrap items-center gap-2">
                @if($connection?->isUsable())
                    <span>LinkedIn connected until {{ $connection->expires_at->format('j M Y') }}.</span>
                @else
                    <span>LinkedIn is not connected, so due posts are sent to your Telegram for you to post by hand.</span>
                @endif
                <form method="POST" action="{{ route('social.linkedin.connect') }}">@csrf<button class="{{ $button }}">{{ $connection ? 'Reconnect' : 'Connect LinkedIn' }}</button></form>
                @if($connection)<form method="POST" action="{{ route('social.linkedin.disconnect') }}">@csrf @method('DELETE')<button class="{{ $button }}">Disconnect</button></form>@endif
            </div>
        @endif
        @if($configured && $missingPages !== [])<p class="mt-2 text-zinc-400">No company page id set for: {{ implode(', ', $missingPages) }}. Those are posted by hand.</p>@endif
    </div>

    @foreach(['Upcoming' => $upcoming, 'Published' => $published] as $heading => $posts)
        <h2 class="mt-6 text-lg font-semibold">{{ $heading }}</h2>
        <ul class="mt-2 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
            @forelse($posts as $post)
                <li class="px-3 py-2">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <a href="{{ route('social.image', $post) }}" target="_blank" class="shrink-0"><img src="{{ route('social.image', $post) }}" alt="{{ $post->graphic['title'] }}" loading="lazy" width="96" height="120" class="rounded border border-zinc-700"></a>
                        <div class="min-w-0 flex-1">
                            <span class="font-medium">{{ $post->style()->label() }} · {{ $post->subject }}</span>
                            <div class="text-zinc-400">{{ ($post->published_at ?? $post->scheduled_at)->format('D j M Y, H:i') }} · {{ \App\Models\SocialPost::STATUSES[$post->status] }}</div>
                            @if($post->error)<div class="text-red-400">{{ $post->error }}</div>@endif
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <button type="button" data-copy-paragraphs data-copy-value="{{ $post->body }}" class="{{ $button }}">Copy text</button>
                            <a href="{{ route('social.image', $post) }}" download="{{ $post->filename() }}" class="{{ $button }}">Save image</a>
                            @if($post->isEditable())<a href="{{ route('social.edit', $post) }}" class="{{ $button }}">Edit</a>@endif
                            @foreach(array_filter([
                                'held' => $post->status === 'queued' ? 'Hold' : null,
                                'queued' => in_array($post->status, ['held', 'failed', 'handover', 'publishing'], true) ? 'Queue again' : null,
                                'published' => $post->status !== 'published' ? 'Mark as posted' : null,
                            ]) as $status => $label)
                                <form method="POST" action="{{ route('social.status', $post) }}" @if($status === 'published') onsubmit="return confirm('Mark as posted? Lore will not publish it.')" @endif>@csrf<input type="hidden" name="status" value="{{ $status }}"><button class="{{ $button }}">{{ $label }}</button></form>
                            @endforeach
                            <form method="POST" action="{{ route('social.destroy', $post) }}" onsubmit="return confirm('Delete this post from Lore? It stays on LinkedIn if already published.')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
                        </div>
                    </div>
                    <details class="mt-1"><summary class="cursor-pointer text-zinc-400">Text</summary><p class="mt-1">{!! nl2br(e($post->body)) !!}</p></details>
                </li>
            @empty
                <li class="px-3 py-2 text-zinc-400">Nothing yet.</li>
            @endforelse
        </ul>
    @endforeach
</x-layouts.app>
