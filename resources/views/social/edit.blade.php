<x-layouts.app title="Edit post">
    <h1 class="text-2xl font-semibold">{{ $post->style()->label() }} · {{ $post->subject }}</h1>
    <a href="{{ route('social.image', $post) }}" target="_blank" class="mt-3 block max-w-sm"><img src="{{ route('social.image', $post) }}" alt="{{ $post->graphic['title'] }}" class="w-full rounded border border-zinc-700"></a>
    <p class="mt-1 text-sm text-zinc-400">To change the infographic, ask Claude.</p>
    <button type="button" data-copy-paragraphs data-copy-value="{{ $post->body }}" class="mt-3 rounded-md border border-zinc-700 px-4 py-1.5 text-sm hover:bg-zinc-800">Copy text</button>
    <a href="{{ route('social.image', $post) }}" download="{{ $post->filename() }}" class="mt-3 inline-block rounded-md border border-zinc-700 px-4 py-1.5 text-sm hover:bg-zinc-800">Save image</a>
    @if($post->status !== 'published')
        <div class="mt-3 flex flex-wrap gap-2">
            @if($post->status === 'queued')
                <form method="POST" action="{{ route('social.status', $post) }}">@csrf<input type="hidden" name="status" value="held"><button class="rounded-md border border-red-500/40 px-4 py-1.5 text-sm text-red-400 hover:bg-red-500/10">Hold this post</button></form>
            @endif
            <form method="POST" action="{{ route('social.status', $post) }}" onsubmit="return confirm('Mark as posted? Lore will not publish it.')">@csrf<input type="hidden" name="status" value="published"><button class="rounded-md border border-zinc-700 px-4 py-1.5 text-sm hover:bg-zinc-800">Mark as posted</button></form>
        </div>
    @endif
    @if($post->isEditable())
        <form method="POST" action="{{ route('social.update', $post) }}" class="mt-4 grid max-w-2xl gap-3 text-sm">
            @csrf @method('PUT')
            <label>Text
                <textarea name="body" rows="14" maxlength="{{ \App\Models\SocialPost::MAX_BODY }}" required class="mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5">{{ old('body', $post->body) }}</textarea>
            </label>
            @error('body')<p class="text-red-400">{{ $message }}</p>@enderror
            <label>Goes out
                <input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at', $post->scheduled_at->format('Y-m-d\TH:i')) }}" class="mt-1 block rounded-md border border-zinc-700 px-3 py-1.5">
            </label>
            @error('scheduled_at')<p class="text-red-400">{{ $message }}</p>@enderror
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Save</button></div>
        </form>
    @endif
</x-layouts.app>
