<x-layouts.app title="Flowline">
    @php($field = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5')
    <h1 class="text-2xl font-semibold">Flowline</h1>
    <p class="mt-1 text-sm text-zinc-400">Give someone an admin account on <a href="{{ config('services.flowline.url') }}" class="text-indigo-300 hover:underline">Flowline</a>. Choose the organization they belong to (or start a new one) and Lore prints a one-time setup link. They open it and pick their own name and password. Nothing is emailed.</p>

    @if($invitation)
        <div class="mt-4 max-w-2xl rounded-lg border-2 border-emerald-500 bg-emerald-950 p-4 text-sm">
            <p class="text-emerald-400">Setup link for {{ $invitation['email'] }} as admin of {{ $invitation['organization'] }}. It is shown only now and works once.</p>
            <div class="mt-2 flex gap-2">
                <input id="setup-link" readonly value="{{ $invitation['link'] }}" onfocus="this.select()" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5 font-mono text-xs">
                <button type="button" id="copy-setup-link" class="shrink-0 rounded-md bg-indigo-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">Copy link</button>
            </div>
            <script>
                document.getElementById('copy-setup-link').addEventListener('click', async (event) => {
                    const input = document.getElementById('setup-link');
                    try {
                        await navigator.clipboard.writeText(input.value);
                    } catch (error) {
                        input.select();
                        document.execCommand('copy');
                    }
                    event.target.textContent = 'Copied';
                    setTimeout(() => { event.target.textContent = 'Copy link'; }, 2000);
                });
            </script>
            <p class="mt-2 text-xs text-zinc-500">Valid until {{ \Illuminate\Support\Carbon::parse($invitation['expires_at'])->toDayDateTimeString() }}.</p>
        </div>
    @endif

    @unless($configured)
        <p class="mt-4 border border-zinc-700 bg-zinc-900 p-3 text-sm text-zinc-400">Set <code>FLOWLINE_URL</code> and <code>FLOWLINE_TOKEN</code> in the server's .env (the token is Flowline's <code>PROVISIONING_TOKEN</code>) to use this page.</p>
    @elseif($organizations === null)
        <p class="mt-4 border border-zinc-700 bg-zinc-900 p-3 text-sm text-red-400">Flowline did not answer. Check that its PROVISIONING_TOKEN matches FLOWLINE_TOKEN here.</p>
    @else
        <form method="POST" action="{{ route('flowline.store') }}" class="mt-5 grid max-w-2xl gap-3 text-sm">
            @php($chosen = old('organization', $organizations ? (string) $organizations[0]['id'] : 'new'))
            @csrf
            @error('flowline')<p class="text-red-400">{{ $message }}</p>@enderror
            <label>Organization
                <select name="organization" id="organization-select" class="{{ $field }}">
                    @foreach($organizations as $organization)
                        <option value="{{ $organization['id'] }}" @selected($chosen == $organization['id'])>{{ $organization['name'] }} ({{ $organization['users'] }} {{ \Illuminate\Support\Str::plural('user', $organization['users']) }})</option>
                    @endforeach
                    <option value="new" @selected($chosen === 'new')>New organization…</option>
                </select>
            </label>
            <label id="new-organization" class="{{ $chosen === 'new' ? '' : 'hidden' }}">Name of the new organization
                <input name="organization_name" maxlength="120" value="{{ old('organization_name') }}" class="{{ $field }}">
            </label>
            @error('organization_name')<p class="text-red-400">{{ $message }}</p>@enderror
            <label>Admin's email address
                <input type="email" name="email" required maxlength="190" value="{{ old('email') }}" class="{{ $field }}">
            </label>
            @error('email')<p class="text-red-400">{{ $message }}</p>@enderror
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Make setup link</button></div>
        </form>
        <script>
            (() => {
                const select = document.getElementById('organization-select');
                const newOrganization = document.getElementById('new-organization');
                const sync = () => newOrganization.classList.toggle('hidden', select.value !== 'new');
                select.addEventListener('change', sync);
                window.addEventListener('pageshow', sync);
                sync();
            })();
        </script>
    @endunless

    <h2 id="vsla" class="mt-10 scroll-mt-4 text-xl font-semibold">Start a VSLA savings group</h2>
    <p class="mt-1 text-sm text-zinc-400">Starting a group on <a href="{{ config('services.vsla.url') }}" class="text-indigo-300 hover:underline">VSLA</a> is by invitation only. Give the person's email address and Lore prints a one-time link that lets them create the group and become its first officer. Nothing is emailed.</p>

    @if($vslaInvitation)
        <div class="mt-4 max-w-2xl rounded-lg border-2 border-emerald-500 bg-emerald-950 p-4 text-sm">
            <p class="text-emerald-400">Sign-up link for {{ $vslaInvitation['email'] }}@if($vslaInvitation['group_name']), group {{ $vslaInvitation['group_name'] }}@endif. It is shown only now and works once.</p>
            <div class="mt-2 flex gap-2">
                <input id="vsla-link" readonly value="{{ $vslaInvitation['link'] }}" onfocus="this.select()" class="min-w-0 flex-1 rounded-md border border-zinc-700 px-3 py-1.5 font-mono text-xs">
                <button type="button" id="copy-vsla-link" class="shrink-0 rounded-md bg-indigo-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">Copy link</button>
            </div>
            <script>
                document.getElementById('copy-vsla-link').addEventListener('click', async (event) => {
                    const input = document.getElementById('vsla-link');
                    try {
                        await navigator.clipboard.writeText(input.value);
                    } catch (error) {
                        input.select();
                        document.execCommand('copy');
                    }
                    event.target.textContent = 'Copied';
                    setTimeout(() => { event.target.textContent = 'Copy link'; }, 2000);
                });
            </script>
            <p class="mt-2 text-xs text-zinc-500">Valid until {{ \Illuminate\Support\Carbon::parse($vslaInvitation['expires_at'])->toDayDateTimeString() }}.</p>
        </div>
    @endif

    @if($vslaInvitation || $errors->hasAny(['vsla', 'vsla_email', 'vsla_group_name']))
        <script>document.getElementById('vsla').scrollIntoView();</script>
    @endif

    @unless($vslaConfigured)
        <p class="mt-4 border border-zinc-700 bg-zinc-900 p-3 text-sm text-zinc-400">Set <code>VSLA_URL</code> and <code>VSLA_TOKEN</code> in the server's .env (the token is VSLA's <code>PROVISIONING_TOKEN</code>) to use this form.</p>
    @else
        <form method="POST" action="{{ route('flowline.vsla.store') }}#vsla" class="mt-5 grid max-w-2xl gap-3 text-sm">
            @csrf
            @error('vsla')<p class="text-red-400">{{ $message }}</p>@enderror
            <label>Officer's email address
                <input type="email" name="vsla_email" required maxlength="190" value="{{ old('vsla_email') }}" class="{{ $field }}">
            </label>
            @error('vsla_email')<p class="text-red-400">{{ $message }}</p>@enderror
            <label>Group name <span class="text-zinc-500">(optional, they can still change it)</span>
                <input name="vsla_group_name" maxlength="120" value="{{ old('vsla_group_name') }}" class="{{ $field }}">
            </label>
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Make sign-up link</button></div>
        </form>
    @endunless

    <h2 class="mt-10 text-xl font-semibold">Links made</h2>
    <p class="mt-1 text-sm text-zinc-400">Every link asked for here, newest first. The links themselves are not kept, so ask for a new one if it was lost or has lapsed.</p>
    @if($log->isEmpty())
        <p class="mt-3 text-sm text-zinc-500">None yet.</p>
    @else
        <table class="mt-3 w-full max-w-4xl text-left text-sm">
            <thead class="text-xs text-zinc-500">
                <tr><th class="py-1 pr-3 font-normal">Made</th><th class="pr-3 font-normal">For</th><th class="pr-3 font-normal">Email</th><th class="pr-3 font-normal">Organization or group</th><th class="pr-3 font-normal">By</th><th class="font-normal">Link</th></tr>
            </thead>
            <tbody>
                @foreach($log as $entry)
                    <tr class="border-t border-zinc-800">
                        <td class="py-1.5 pr-3 text-zinc-400">{{ $entry->created_at->format('j M Y H:i') }}</td>
                        <td class="pr-3">{{ \App\Models\ProvisioningInvitation::KINDS[$entry->kind] ?? $entry->kind }}</td>
                        <td class="pr-3">{{ $entry->email }}</td>
                        <td class="pr-3">{{ $entry->target_name ?? '—' }}</td>
                        <td class="pr-3 text-zinc-400">{{ $entry->user?->name ?? '—' }}</td>
                        <td class="{{ $entry->hasExpired() ? 'text-zinc-500' : 'text-emerald-400' }}">{{ $entry->hasExpired() ? 'Lapsed '.$entry->expires_at->format('j M') : 'Valid until '.$entry->expires_at->format('j M') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
