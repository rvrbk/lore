<x-layouts.app :title="'Edit '.$upload->title">
    <a href="{{ route('library.index') }}" class="text-sm text-zinc-400 hover:underline">← Uploads</a>
    <h1 class="mt-1 text-2xl font-semibold">Edit upload</h1>
    <p class="mt-1 break-all text-sm text-zinc-400">{{ $upload->original_name }} · {{ $upload->humanSize() }}</p>
    <form method="POST" action="{{ route('library.update', $upload) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
        @csrf @method('PUT')
        @include('library._fields')
        <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save</button></div>
    </form>
</x-layouts.app>
