<x-layouts.app :title="$deck->title">
<div data-unsaved-guard>
    <div class="text-xs text-zinc-400"><a href="{{ route('decks.index') }}" class="hover:underline">Decks</a></div>
    <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold break-words">{{ $deck->title }}</h1>
        <div class="flex flex-wrap gap-2 text-sm">
            <a href="{{ route('decks.present', $deck) }}" class="rounded bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700">Present</a>
            <a href="{{ route('decks.present', [$deck, 'print' => 1]) }}" class="rounded border px-3 py-1.5 hover:bg-zinc-800">PDF</a>
            <a href="{{ route('decks.pptx', $deck) }}" class="rounded border px-3 py-1.5 hover:bg-zinc-800">PowerPoint</a>
            <a href="{{ route('decks.ledger.index') }}" class="rounded border px-3 py-1.5 hover:bg-zinc-800">Ledger</a>
        </div>
    </div>
    <form method="POST" action="{{ route('decks.update', $deck) }}" class="mt-4 flex flex-wrap gap-2 text-sm">
        @csrf @method('PUT')
        <input name="title" value="{{ $deck->title }}" required maxlength="200" aria-label="Deck title" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5">
        <select name="style" aria-label="Style" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-1.5">
            @foreach(\App\Support\PdfStyle::cases() as $style)<option value="{{ $style->value }}" @selected($style === $deck->style)>{{ $style->label() }}</option>@endforeach
        </select>
        <button class="rounded-md border px-3 py-1.5 hover:bg-zinc-800">Save</button>
    </form>
    @if($errors->any())<p class="mt-2 text-sm text-red-400">{{ $errors->first() }}</p>@endif
    <p class="mt-4 text-xs text-zinc-400">On cards, steps, columns and gallery slides, each line starting with ### begins a new box. Each slide is saved on its own.</p>

    <ol class="mt-3 space-y-3 text-sm">
        @foreach($slides as $slide)
            <li id="slide-{{ $slide->id }}" class="border border-zinc-800 bg-zinc-900 p-3">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <span class="font-semibold text-zinc-400">Slide {{ $loop->iteration }}</span>
                    <div class="flex gap-1">
                        @foreach(['up' => '↑', 'down' => '↓'] as $direction => $arrow)
                            <form method="POST" action="{{ route('decks.slides.move', [$deck, $slide]) }}">@csrf<input type="hidden" name="direction" value="{{ $direction }}"><button class="rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800" aria-label="Move slide {{ $loop->parent->iteration }} {{ $direction }}">{{ $arrow }}</button></form>
                        @endforeach
                        <form method="POST" action="{{ route('decks.slides.destroy', [$deck, $slide]) }}" onsubmit="return confirm('Remove this slide?')">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Remove</button></form>
                    </div>
                </div>
                <form method="POST" action="{{ route('decks.slides.update', [$deck, $slide]) }}" class="space-y-2">
                    @csrf @method('PUT')
                    @include('decks._fields', ['slide' => $slide])
                    <button class="rounded-md border px-3 py-1.5 hover:bg-zinc-800">Save slide</button>
                </form>
            </li>
        @endforeach
    </ol>

    <form method="POST" action="{{ route('decks.slides.store', $deck) }}" class="mt-4 space-y-2 border border-dashed border-zinc-700 p-3 text-sm">
        @csrf
        <h2 class="font-semibold">Add slide</h2>
        @include('decks._fields', ['slide' => null])
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Add slide</button>
    </form>
</div>
</x-layouts.app>
