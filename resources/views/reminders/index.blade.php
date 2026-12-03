<x-layouts.app title="Reminders">
    <h1 class="text-2xl font-semibold">Reminders</h1>
    <details class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3" @if($errors->any() && old('form_id', 'new') === 'new') open @endif>
        <summary class="cursor-pointer text-sm font-medium">New reminder</summary>
        <div class="mt-3">@include('partials.reminder-form', ['pages' => $pages, 'tasks' => $tasks, 'reminder' => null])</div>
    </details>
    <form method="GET" action="{{ route('reminders.index') }}" role="search" class="mt-4 flex gap-2">
        @if($activeTag)<input type="hidden" name="tag" value="{{ $activeTag }}">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="Search reminders…" aria-label="Search reminders" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5 text-sm">
        <button class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm hover:bg-zinc-800">Search</button>
    </form>
    @if($tags->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('reminders.index', array_filter(['q' => $search])) }}" class="border px-2.5 py-1 hover:bg-zinc-800 {{ $activeTag ? 'border-zinc-700 text-zinc-300' : 'border-indigo-500 bg-indigo-500/15 text-zinc-100' }}">All</a>
            @foreach($tags as $tag)
                <a href="{{ route('reminders.index', array_filter(['q' => $search, 'tag' => $tag->name])) }}" class="border px-2.5 py-1 hover:bg-zinc-800 {{ $activeTag === $tag->name ? 'border-indigo-500 bg-indigo-500/15 text-zinc-100' : 'border-zinc-700 text-indigo-300' }}">#{{ $tag->name }}</a>
            @endforeach
        </div>
    @endif
    <ul class="mt-6 space-y-2">
        @forelse($open as $reminder) @include('partials.reminder-row', ['reminder' => $reminder]) @empty <li class="text-sm text-zinc-400">{{ $filtering ? 'No open reminders match.' : 'No open reminders.' }}</li> @endforelse
    </ul>
    @if($done->isNotEmpty())
        <h2 class="mt-8 mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">{{ $filtering ? 'Completed' : 'Recently completed' }}</h2>
        <ul class="space-y-2">@foreach($done as $reminder) @include('partials.reminder-row', ['reminder' => $reminder]) @endforeach</ul>
    @endif
</x-layouts.app>
