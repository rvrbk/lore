<x-layouts.app title="Uploads">
    @php($filters = array_filter(['q' => $search, 'category' => $activeCategory, 'tag' => $activeTag]))
    @php($chip = fn (bool $active) => 'border px-2.5 py-1 hover:bg-zinc-800 '.($active ? 'border-indigo-500 bg-indigo-500/15 text-zinc-100' : 'border-zinc-700 text-zinc-300'))
    <h1 class="text-2xl font-semibold">Uploads</h1>
    <details class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3" @if($errors->any()) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Upload a file</summary>
        <form method="POST" action="{{ route('library.store') }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-2">
            @csrf
            <input type="file" name="file" required aria-label="File" class="text-sm sm:col-span-2">
            <p class="text-xs text-zinc-400 sm:col-span-2">Up to 100 MB: PDF, images, Word, Excel, PowerPoint, text, CSV or zip.</p>
            @include('library._fields', ['upload' => null])
            <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Upload</button></div>
        </form>
    </details>
    <form method="GET" action="{{ route('library.index') }}" role="search" class="mt-4 flex gap-2">
        @foreach(Arr::except($filters, 'q') as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <input type="search" name="q" value="{{ $search }}" placeholder="Search uploads…" aria-label="Search uploads" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5 text-sm">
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
    <ul class="mt-4 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
        @forelse($uploads as $upload)
            <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
                <div class="min-w-0">
                    <a href="{{ route('library.download', $upload) }}" class="font-medium hover:underline">{{ $upload->title }}</a>
                    <div class="break-all text-zinc-400">{{ collect([$upload->category, $upload->original_name, $upload->humanSize(), $upload->created_at->format('j M Y')])->filter()->implode(' · ') }}</div>
                    @if($upload->description)<div class="text-zinc-400">{{ Str::limit($upload->description, 200) }}</div>@endif
                    @if($upload->tags->isNotEmpty())<div class="text-indigo-300">@foreach($upload->tags as $tag)<a href="{{ route('library.index', ['tag' => $tag->name]) }}" class="mr-2 hover:underline">#{{ $tag->name }}</a>@endforeach</div>@endif
                </div>
                <div class="flex gap-1">
                    <a href="{{ route('library.edit', $upload) }}" class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">Edit</a>
                    <form method="POST" action="{{ route('library.destroy', $upload) }}" onsubmit="return confirm('Delete this file? This cannot be undone.')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
                </div>
            </li>
        @empty
            <li class="px-3 py-2 text-zinc-400">{{ $filters === [] ? 'No uploads yet.' : 'No uploads match.' }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $uploads->links() }}</div>
</x-layouts.app>
