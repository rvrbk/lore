<x-layouts.app :title="$workspace->name">
    <h1 class="text-2xl font-semibold">Settings</h1>
    <div class="mt-4">@include('settings._nav')</div>
    <p class="mt-2 text-sm"><a href="{{ route('admin.workspaces.index') }}" class="text-zinc-400 underline">All workspaces</a></p>

    @if(session('status'))<p class="mt-4 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @if($errors->any())<ul class="mt-4 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif

    @php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <h2 class="mt-6 text-lg font-semibold">{{ $workspace->name }}@if($workspace->is_operator) <span class="ml-2 rounded border border-indigo-500/40 px-1.5 text-xs font-normal text-indigo-300">operator</span>@endif</h2>

    <form method="POST" action="{{ route('admin.workspaces.update', $workspace) }}" class="mt-3 space-y-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
        @csrf @method('PUT')
        <label class="block"><span class="text-zinc-400">Name</span>
            <input name="name" value="{{ old('name', $workspace->name) }}" required maxlength="100" class="{{ $input }} mt-1 block w-full max-w-sm"></label>
        <fieldset>
            <legend class="text-zinc-400">Modules</legend>
            <p class="mt-1 text-zinc-500">The core (pages, board, reminders, assets, calendar) is always on.@unless($workspace->is_operator) Internal tools such as sites, deploys, prospects and posts exist only in the operator workspace.@endunless</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                @foreach($workspace->toggleableModules() as $key)
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="modules[]" value="{{ $key }}" @checked($workspace->hasModule($key))>{{ \App\Support\Modules::MODULES[$key]['label'] }}@if(\App\Support\Modules::MODULES[$key]['tier'] === 'internal') <span class="text-zinc-500">(internal)</span>@endif</label>
                @endforeach
            </div>
        </fieldset>
        <button class="rounded bg-indigo-600 px-3 py-1.5 text-white hover:bg-indigo-700">Save</button>
    </form>

    <h2 class="mt-8 text-lg font-semibold">Invitations</h2>
    <div class="mt-2 border border-zinc-800 bg-zinc-900 p-4 text-sm">
        <p class="text-zinc-400">Nobody can sign up without an invitation. Each link works once, for {{ \App\Models\Invitation::VALID_DAYS }} days, and lets the person in without further approval. Lore sends nothing itself: copy the link and send it.</p>
        <form method="POST" action="{{ route('admin.workspaces.invitations.store', $workspace) }}" class="mt-3 flex flex-wrap gap-2">
            @csrf
            <input type="email" name="email" maxlength="255" placeholder="Email (optional, locks the link to it)" aria-label="Invitee email" class="min-w-64 flex-1 rounded border border-zinc-700 px-3 py-1.5">
            <button class="{{ $input }}">Make invitation</button>
        </form>
        @foreach($invitations->filter->isOpen() as $invitation)
            <div class="mt-3 border-t border-zinc-800 pt-3" data-open-invitation>
                <p class="break-all"><code class="select-all">{{ route('register', ['invite' => $invitation->token]) }}</code></p>
                <p class="mt-1 flex flex-wrap items-center gap-3 text-zinc-400">
                    <span>@if($invitation->email){{ $invitation->email }} · @endif expires {{ $invitation->expires_at->format('j M Y') }}</span>
                    <form method="POST" action="{{ route('admin.invitations.destroy', $invitation) }}" onsubmit="return confirm('Revoke this invitation?')">@csrf @method('DELETE')<button class="text-red-400 underline">Revoke</button></form>
                </p>
            </div>
        @endforeach
        @foreach($invitations->reject->isOpen() as $invitation)
            <p class="mt-2 text-zinc-500">
                @if($invitation->accepted_at)Accepted by {{ $invitation->acceptedBy?->username ?? 'an account since removed' }} on {{ $invitation->accepted_at->format('j M Y') }}@else Expired {{ $invitation->expires_at->format('j M Y') }}@if($invitation->email) · {{ $invitation->email }}@endif @endif
            </p>
        @endforeach
    </div>

    <h2 class="mt-8 text-lg font-semibold">Members ({{ $members->count() }})</h2>
    @forelse($members as $member)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-4 border border-zinc-800 bg-zinc-900 p-4 text-sm">
            <div>
                <div class="font-medium">{{ $member->username }}@unless($member->isApproved()) <span class="ml-2 text-amber-300">waiting for approval</span>@endunless</div>
                <div class="text-zinc-400">{{ $member->email }}</div>
            </div>
            @unless($member->is(auth()->user()) || $member->hasRole(\App\Models\User::ROLE_ADMIN))
                <form method="POST" action="{{ route('admin.users.workspace', $member) }}" class="flex items-center gap-2" title="What {{ $member->username }} made so far stays with this workspace.">
                    @csrf @method('PUT')
                    <select name="workspace_id" aria-label="Move {{ $member->username }} to" class="{{ $input }}">
                        @foreach($otherWorkspaces as $other)<option value="{{ $other->id }}">{{ $other->name }}</option>@endforeach
                    </select>
                    <button class="{{ $input }}" @disabled($otherWorkspaces->isEmpty())>Move</button>
                </form>
            @endunless
        </div>
    @empty
        <p class="mt-3 text-sm text-zinc-400">Nobody belongs to this workspace.</p>
    @endforelse

    @if(! $workspace->is_operator && $members->isEmpty())
        <form method="POST" action="{{ route('admin.workspaces.destroy', $workspace) }}" onsubmit="return confirm('Delete {{ e($workspace->name) }}?')" class="mt-6">@csrf @method('DELETE')<button class="text-sm text-red-400 hover:underline">Delete this workspace</button></form>
    @endif
</x-layouts.app>
