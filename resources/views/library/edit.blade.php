<x-layouts.app :title="'Edit '.$upload->title">
    <a href="{{ route('library.index') }}" class="text-sm text-zinc-400 hover:underline">← Assets</a>
    <h1 class="mt-1 text-2xl font-semibold">Edit asset</h1>
    <p class="mt-1 break-all text-sm text-zinc-400">{{ $upload->original_name }} · {{ $upload->humanSize() }}</p>
    @if($upload->tags->isNotEmpty())<div class="mt-2 flex flex-wrap gap-1">@foreach($upload->tags as $tag) @include('partials.tag-chip', ['tag' => $tag]) @endforeach</div>@endif
    <section class="mt-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
        <h2 class="font-semibold text-zinc-300">Download</h2>
        @if($upload->isConvertibleImage())
            <form method="GET" action="{{ route('library.download', $upload) }}" class="mt-2 grid gap-3 sm:grid-cols-2">
                @include('library._format-fields')
                <div class="flex gap-2 sm:col-span-2">
                    <button class="rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Download</button>
                    <button type="button" hidden data-save-to-photos="{{ route('library.download', ['upload' => $upload, 'inline' => 1]) }}" data-filename="{{ str_replace(['/', '\\'], '-', $upload->original_name) }}" class="rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Save to Photos</button>
                </div>
            </form>
        @else
            <a href="{{ route('library.download', $upload) }}" class="mt-2 inline-block rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Download {{ $upload->original_name }}</a>
        @endif
    </section>
    <section class="mt-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
        <h2 class="font-semibold text-zinc-300">Share</h2>
        @if($upload->isShared())
            <p class="mt-1 text-zinc-400">Anyone with this link can see and download this file{{ $upload->isConvertibleImage() ? ', in any format and size' : '' }}.</p>
            <input type="text" readonly value="{{ $upload->shareUrl() }}" onfocus="this.select()" aria-label="Share link" class="mt-2 w-full rounded-md border border-zinc-700 px-3 py-1.5">
            <div class="mt-2 flex gap-2">
                <form method="POST" action="{{ route('library.share', $upload) }}" onsubmit="return confirm('Make a new link? The current link stops working.')">@csrf<button class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">New link</button></form>
                <form method="POST" action="{{ route('library.unshare', $upload) }}">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Stop sharing</button></form>
            </div>
        @else
            <p class="mt-1 text-zinc-400">Not shared. Sharing makes a secret link that works without logging in.</p>
            <form method="POST" action="{{ route('library.share', $upload) }}" class="mt-2">@csrf<button class="rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Create share link</button></form>
        @endif
    </section>
    <form method="POST" action="{{ route('library.update', $upload) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
        @csrf @method('PUT')
        @include('library._fields')
        <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save</button></div>
    </form>
</x-layouts.app>
