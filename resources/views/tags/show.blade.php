<x-layouts.app :title="'#'.$tag->name">
    <a href="{{ route('tags.index') }}" class="text-sm text-zinc-400 hover:underline">← All tags</a>
    <h1 class="mt-1 text-2xl font-semibold">#{{ $tag->name }}</h1>

    <section class="mt-6">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">Pages ({{ $pages->count() }})</h2>
        <ul class="divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
            @forelse($pages as $p)
                <li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('pages.show', $p) }}" class="font-medium hover:underline">{{ $p->title }}</a><span class="text-zinc-400">{{ $p->space->name }}</span></li>
            @empty
                <li class="px-3 py-2 text-zinc-400">No pages with this tag.</li>
            @endforelse
        </ul>
    </section>

    <section class="mt-8">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">Tasks ({{ $tasks->count() }})</h2>
        <ul class="divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
            @forelse($tasks as $task)
                <li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('tasks.index', ['tag' => $tag->name]) }}" class="hover:underline">{{ $task->title }}</a><span class="text-zinc-400">{{ \App\Models\Task::STATUSES[$task->status] }}</span></li>
            @empty
                <li class="px-3 py-2 text-zinc-400">No tasks with this tag.</li>
            @endforelse
        </ul>
    </section>

    <section class="mt-8">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">Reminders ({{ $reminders->count() }})</h2>
        <ul class="divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
            @forelse($reminders as $reminder)
                <li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('reminders.index', ['tag' => $tag->name]) }}" class="hover:underline {{ $reminder->completed_at ? 'text-zinc-500 line-through' : '' }}">{{ $reminder->title }}</a><span class="text-zinc-400">{{ $reminder->due_at->format('j M Y g:i A') }}</span></li>
            @empty
                <li class="px-3 py-2 text-zinc-400">No reminders with this tag.</li>
            @endforelse
        </ul>
    </section>

    <section class="mt-8">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">Uploads ({{ $uploads->count() }})</h2>
        <ul class="divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
            @forelse($uploads as $upload)
                <li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('library.download', $upload) }}" class="hover:underline">{{ $upload->title }}</a><span class="text-zinc-400">{{ $upload->category }}</span></li>
            @empty
                <li class="px-3 py-2 text-zinc-400">No uploads with this tag.</li>
            @endforelse
        </ul>
    </section>

    @if($contacts->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-400">Contacts ({{ $contacts->count() }})</h2>
            <ul class="divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
                @foreach($contacts as $contact)
                    <li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('contacts.show', $contact) }}" class="hover:underline">{{ $contact->name }}</a><span class="text-zinc-400">{{ $contact->company }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
