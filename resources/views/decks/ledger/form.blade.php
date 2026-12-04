<x-layouts.app :title="$entry->exists ? $entry->title : 'New ledger entry'">
    <div class="text-xs text-zinc-400"><a href="{{ route('decks.index') }}" class="hover:underline">Decks</a> / <a href="{{ route('decks.ledger.index') }}" class="hover:underline">Ledger</a></div>
    <h1 class="mt-1 text-2xl font-semibold">{{ $entry->exists ? 'Edit entry' : 'New entry' }}</h1>
    <form method="POST" action="{{ $entry->exists ? route('decks.ledger.update', $entry) : route('decks.ledger.store') }}" class="mt-4 space-y-3">
        @csrf
        @if($entry->exists) @method('PUT') @endif
        <input name="title" value="{{ old('title', $entry->title) }}" placeholder="Title, for example Vision" required maxlength="200" aria-label="Title" class="w-full rounded-md border border-zinc-700 px-3 py-2 text-xl font-semibold">
        @include('partials.markdown-editor', ['value' => old('body', $entry->body), 'rows' => 14])
        @if($errors->any())<p class="text-sm text-red-400">{{ $errors->first() }}</p>@endif
        <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Save</button>
        <a href="{{ route('decks.ledger.index') }}" class="px-4 py-2 text-sm text-zinc-400 hover:text-zinc-100">Cancel</a>
    </form>
</x-layouts.app>
