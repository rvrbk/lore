<x-layouts.app title="Ledger">
    <div class="text-xs text-zinc-400"><a href="{{ route('decks.index') }}" class="hover:underline">Decks</a></div>
    <div class="mt-1 flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Ledger</h1>
        <a href="{{ route('decks.ledger.create') }}" class="rounded bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">New entry</a>
    </div>
    <p class="mt-2 text-sm text-zinc-400">Facts your decks share. Change one here and every slide that uses it follows.</p>
    @if(session('error'))<p class="mt-3 text-sm text-red-400">{{ session('error') }}</p>@endif
    <ul class="mt-4 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
        @forelse($entries as $entry)
            <li class="flex items-center justify-between gap-3 px-3 py-2">
                <a href="{{ route('decks.ledger.edit', $entry) }}" class="min-w-0 truncate font-medium hover:underline">{{ $entry->title }}</a>
                <div class="flex shrink-0 gap-1">
                    @foreach(['up' => '↑', 'down' => '↓'] as $direction => $arrow)
                        <form method="POST" action="{{ route('decks.ledger.move', $entry) }}">@csrf<input type="hidden" name="direction" value="{{ $direction }}"><button class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800" aria-label="Move {{ $entry->title }} {{ $direction }}">{{ $arrow }}</button></form>
                    @endforeach
                    <form method="POST" action="{{ route('decks.ledger.destroy', $entry) }}" onsubmit="return confirm('Delete this ledger entry?')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
                </div>
            </li>
        @empty
            <li class="px-3 py-2 text-zinc-400">No entries yet. Start with your vision or your services.</li>
        @endforelse
    </ul>
</x-layouts.app>
