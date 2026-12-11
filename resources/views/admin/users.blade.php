<x-layouts.app title="Approvals and roles">
    <h1 class="text-2xl font-semibold">Settings</h1>
    <div class="mt-4">@include('settings._nav')</div>
    <p class="mt-2 max-w-2xl text-sm text-zinc-400">New accounts cannot log in until you approve them. You get a Telegram message when someone registers.</p>

    @if(session('status'))<p class="mt-4 text-sm text-emerald-400">{{ session('status') }}</p>@endif

    @forelse($pendingUsers as $pending)
        <section class="mt-4 flex items-center justify-between gap-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
            <div>
                <div class="font-medium">{{ $pending->username }}</div>
                <div class="text-zinc-400">{{ $pending->email }} · registered {{ $pending->created_at->diffForHumans() }} · workspace {{ $pending->workspace?->name }}</div>
            </div>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('admin.users.approve', $pending) }}">@csrf<button class="rounded bg-indigo-600 px-3 py-1.5 text-white hover:bg-indigo-700">Approve</button></form>
                <form method="POST" action="{{ route('admin.users.reject', $pending) }}" onsubmit="return confirm('Reject and remove {{ $pending->username }}?')">@csrf @method('DELETE')<button class="rounded border px-3 py-1.5 text-red-400 hover:bg-red-500/10">Reject</button></form>
            </div>
        </section>
    @empty
        <p class="mt-6 text-sm text-zinc-400">Nobody is waiting for approval.</p>
    @endforelse

    <h2 class="mt-10 text-lg font-semibold">Roles</h2>
    <p class="mt-1 max-w-2xl text-sm text-zinc-400">A role decides which menu items someone sees. Admins see everything, Users see everything except the admin tools, Developers see the site and server tools, Members see the board, reminders, assets, tags and scheduling. An account can hold several roles and switches between them in the sidebar. It shapes the menu only.</p>
    @error('delete')<p class="mt-3 text-sm text-red-400">{{ $message }}</p>@enderror
    @foreach($approvedUsers as $member)
        <form method="POST" action="{{ route('admin.users.role', $member) }}" class="mt-3 flex flex-wrap items-center justify-between gap-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
            @csrf @method('PUT')
            <div>
                <div class="font-medium">{{ $member->username }}</div>
                <div class="text-zinc-400">{{ $member->email }} · <a href="{{ route('admin.workspaces.show', $member->workspace_id) }}" class="underline">{{ $member->workspace?->name }}</a></div>
            </div>
            @php($self = $member->is(auth()->user()))
            <div class="flex flex-wrap items-center gap-4">
                @foreach(\App\Models\User::ROLES as $value => $label)
                    @if($self && $value === \App\Models\User::ROLE_ADMIN)
                        <label class="flex items-center gap-1.5 text-zinc-500"><input type="checkbox" checked disabled>{{ $label }} (you keep this)</label>
                    @else
                        <label class="flex items-center gap-1.5"><input type="checkbox" name="roles[]" value="{{ $value }}" @checked($member->hasRole($value))>{{ $label }}</label>
                    @endif
                @endforeach
                <button class="rounded bg-indigo-600 px-3 py-1.5 text-white hover:bg-indigo-700">Save</button>
            </div>
        </form>
        @unless($member->is(auth()->user()) || $member->isAdmin())
            <form method="POST" action="{{ route('admin.users.destroy', $member) }}" onsubmit="return confirm('Delete {{ $member->username }} and everything they own? This cannot be undone.')" class="mt-1 text-right">@csrf @method('DELETE')<button class="text-xs text-red-400 hover:underline">Delete {{ $member->username }}</button></form>
        @endunless
    @endforeach
</x-layouts.app>
