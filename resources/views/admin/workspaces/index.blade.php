<x-layouts.app title="Workspaces">
    <h1 class="text-2xl font-semibold">Settings</h1>
    <div class="mt-4">@include('settings._nav')</div>
    <p class="mt-2 max-w-2xl text-sm text-zinc-400">A workspace is a team and everything it shares: pages, cards, files and clients. Its modules decide what its members see and what their assistant can do. People join a workspace by invitation; make one on the workspace's page.</p>

    @if(session('status'))<p class="mt-4 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @error('delete')<p class="mt-4 text-sm text-red-400">{{ $message }}</p>@enderror

    @php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <h2 class="mt-8 text-lg font-semibold">New workspace</h2>
    <form method="POST" action="{{ route('admin.workspaces.store') }}" class="mt-2 flex flex-wrap items-center gap-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
        @csrf
        <input name="name" value="{{ old('name') }}" required maxlength="100" placeholder="Workspace name" aria-label="Workspace name" class="{{ $input }}">
        @foreach($optional as $key)
            <label class="flex items-center gap-1.5"><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, old('modules', []), true))>{{ \App\Support\Modules::MODULES[$key]['label'] }}</label>
        @endforeach
        <button class="rounded bg-indigo-600 px-3 py-1.5 text-white hover:bg-indigo-700">Create</button>
    </form>
    @error('name')<p class="mt-2 text-sm text-red-400">{{ $message }}</p>@enderror

    <h2 class="mt-8 text-lg font-semibold">Workspaces</h2>
    @foreach($workspaces as $workspace)
        <a href="{{ route('admin.workspaces.show', $workspace) }}" class="mt-3 block border border-zinc-800 bg-zinc-900 p-4 text-sm hover:border-zinc-600">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-medium">{{ $workspace->name }}@if($workspace->is_operator) <span class="ml-2 rounded border border-indigo-500/40 px-1.5 text-xs text-indigo-300">operator</span>@endif</span>
                <span class="text-zinc-400">{{ $workspace->users_count }} {{ \Illuminate\Support\Str::plural('member', $workspace->users_count) }}</span>
            </div>
            <div class="mt-1 text-zinc-400">
                @foreach($workspace->modules as $key){{ \App\Support\Modules::MODULES[$key]['label'] ?? $key }}@unless($loop->last) · @endunless @endforeach
            </div>
        </a>
    @endforeach
</x-layouts.app>
