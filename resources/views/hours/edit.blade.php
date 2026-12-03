<x-layouts.app title="Edit hours">
    @include('hours.nav')
    <form method="POST" action="{{ route('hours.update', $entry) }}" class="mt-4 grid max-w-2xl gap-3 sm:grid-cols-2">
        @csrf @method('PUT')
        @include('hours.fields')
        <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save changes</button></div>
    </form>
</x-layouts.app>
