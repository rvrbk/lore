<x-layouts.app title="Decks">
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Decks</h1>
        <a href="{{ route('decks.ledger.index') }}" class="rounded border px-3 py-1.5 text-sm hover:bg-zinc-800">Ledger</a>
    </div>
    <ul class="mt-4 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
        @forelse($decks as $deck)
            <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
                <div class="min-w-0"><a href="{{ route('decks.edit', $deck) }}" class="font-medium hover:underline">{{ $deck->title }}</a> <span class="text-zinc-400">· {{ $deck->slides_count }} {{ Str::plural('slide', $deck->slides_count) }} · {{ $deck->style->label() }}</span></div>
                <div class="flex gap-1">
                    <a href="{{ route('decks.present', $deck) }}" class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">Present</a>
                    <form method="POST" action="{{ route('decks.duplicate', $deck) }}">@csrf<button class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800">Duplicate</button></form>
                    <form method="POST" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm('Delete this deck?')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
                </div>
            </li>
        @empty
            <li class="px-3 py-2 text-zinc-400">No decks yet.</li>
        @endforelse
    </ul>
    <form method="POST" action="{{ route('decks.store') }}" class="mt-4 flex flex-wrap gap-2 text-sm">
        @csrf
        <input name="title" value="{{ old('title') }}" placeholder="New deck title" required maxlength="200" aria-label="New deck title" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5">
        <select name="style" aria-label="Style" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-1.5">
            @foreach(\App\Support\PdfStyle::cases() as $style)<option value="{{ $style->value }}">{{ $style->label() }}</option>@endforeach
        </select>
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Create deck</button>
    </form>
    @if($errors->any())<p class="mt-2 text-sm text-red-400">{{ $errors->first() }}</p>@endif
</x-layouts.app>
