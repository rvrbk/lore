<x-layouts.app title="Assets">
    @php($filters = array_filter(['q' => $search, 'category' => $activeCategory, 'tag' => $activeTag]))
    @php($chip = fn (bool $active) => 'border px-2.5 py-1 hover:bg-zinc-800 '.($active ? 'border-indigo-500 bg-indigo-500/15 text-zinc-100' : 'border-zinc-700 text-zinc-300'))
    <h1 class="text-2xl font-semibold">Assets</h1>
    <details class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3" @if($errors->any()) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Add an asset</summary>
        <form method="POST" action="{{ route('library.store') }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-2">
            @csrf
            <input type="file" name="file" required aria-label="File" class="text-sm sm:col-span-2">
            <p class="text-xs text-zinc-400 sm:col-span-2">Up to 100 MB: PDF, images, Word, Excel, PowerPoint, text, CSV or zip.</p>
            @include('library._fields', ['upload' => null])
            <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Add</button></div>
        </form>
    </details>
    <form method="GET" action="{{ route('library.index') }}" role="search" class="mt-4 flex gap-2">
        @foreach(Arr::except($filters, 'q') as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <input type="search" name="q" value="{{ $search }}" placeholder="Search assets…" aria-label="Search assets" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5 text-sm">
        <button class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm hover:bg-zinc-800">Search</button>
    </form>
    @if($categories !== [])
        <div class="mt-3 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('library.index', Arr::except($filters, 'category')) }}" class="{{ $chip($activeCategory === '') }}">All categories</a>
            @foreach($categories as $name)<a href="{{ route('library.index', ['category' => $name] + $filters) }}" class="{{ $chip($activeCategory === $name) }}">{{ $name }}</a>@endforeach
        </div>
    @endif
    @if($tags->isNotEmpty())
        <div class="mt-2 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('library.index', Arr::except($filters, 'tag')) }}" class="{{ $chip($activeTag === '') }}">All tags</a>
            @foreach($tags as $tag)<a href="{{ route('library.index', ['tag' => $tag->name] + $filters) }}" class="{{ $chip($activeTag === $tag->name) }}">#{{ $tag->name }}</a>@endforeach
        </div>
    @endif
    <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @forelse($uploads as $upload)
            <li class="flex flex-col border border-zinc-800 bg-zinc-900 text-sm">
                <a href="{{ route('library.edit', $upload) }}" class="@if($upload->isConvertibleImage())animate-pulse @endif relative flex h-40 items-center justify-center overflow-hidden bg-zinc-950" aria-label="Open {{ $upload->title }}">
                    @if($upload->isConvertibleImage())
                        <span class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
                            <span class="size-6 animate-spin rounded-full border-2 border-zinc-600 border-t-indigo-500"></span>
                        </span>
                        <img src="{{ route('library.download', ['upload' => $upload, 'format' => 'webp', 'width' => 320, 'inline' => 1]) }}" alt="" loading="lazy"
                            onload="this.classList.remove('opacity-0');this.parentElement.classList.remove('animate-pulse');this.previousElementSibling.remove()"
                            onerror="this.parentElement.classList.remove('animate-pulse');this.previousElementSibling.remove()"
                            class="relative size-full object-contain opacity-0 transition-opacity duration-300">
                    @else
                        <span class="font-pixel text-xs text-zinc-500">{{ strtoupper(pathinfo($upload->original_name, PATHINFO_EXTENSION)) }}</span>
                    @endif
                </a>
                <div class="min-w-0 flex-1 p-3">
                    <a href="{{ route('library.edit', $upload) }}" class="break-words font-medium hover:underline">{{ $upload->title }}</a>
                    @if($upload->isShared())<span class="ml-1 rounded border border-emerald-500/40 px-1.5 text-xs text-emerald-400">Shared</span>@endif
                    <div class="break-all text-zinc-400">{{ collect([$upload->category, $upload->humanSize(), $upload->created_at->format('j M Y')])->filter()->implode(' · ') }}</div>
                    @if($upload->description)<div class="text-zinc-400">{{ Str::limit($upload->description, 100) }}</div>@endif
                    @if($upload->tags->isNotEmpty())<div class="mt-1 flex flex-wrap gap-1">@foreach($upload->tags as $tag) @include('partials.tag-chip', ['tag' => $tag]) @endforeach</div>@endif
                </div>
                <div class="flex gap-1 border-t border-zinc-800 p-2">
                    <a href="{{ route('library.download', $upload) }}" class="@if($upload->isConvertibleImage())max-md:[.can-share-files_&]:hidden @endif rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">Download</a>
                    @if($upload->isConvertibleImage())<button type="button" hidden data-save-to-photos="{{ route('library.download', ['upload' => $upload, 'inline' => 1]) }}" data-filename="{{ str_replace(['/', '\\'], '-', $upload->original_name) }}" title="Save to Photos" aria-label="Save to Photos" class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800 md:hidden"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 8.25H7.5a2.25 2.25 0 0 0-2.25 2.25v9a2.25 2.25 0 0 0 2.25 2.25h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25H15M9 12l3 3m0 0 3-3m-3 3V2.25"/></svg></button>@endif
                    <a href="{{ route('library.edit', $upload) }}" class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">Share &amp; edit</a>
                    <form method="POST" action="{{ route('library.destroy', $upload) }}" class="ml-auto" onsubmit="return confirm('Delete this file? This cannot be undone.')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
                </div>
            </li>
        @empty
            <li class="col-span-full border border-zinc-800 bg-zinc-900 px-3 py-2 text-sm text-zinc-400">{{ $filters === [] ? 'No assets yet.' : 'No assets match.' }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $uploads->links() }}</div>
</x-layouts.app>
