<x-layouts.guest title="Allow access">
    <h1 class="text-base">Allow {{ $client->name }} into your Lore?</h1>
    <p class="mt-2 text-sm text-zinc-400">It will be able to read and change what you can, as <span class="text-zinc-200">{{ $user->username }}</span>: pages, the board, reminders, files and, for admins, the books.</p>
    <p class="mt-2 text-sm text-zinc-400">You will be sent back to <span class="text-zinc-200">{{ parse_url($request->query('redirect_uri') ?? $client->redirect_uris[0], PHP_URL_HOST) }}</span>. Only allow this if you just started connecting it yourself.</p>
    <div class="mt-5 flex gap-2">
        <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Allow</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="w-full rounded-md border border-zinc-700 px-4 py-2 text-sm hover:bg-zinc-800">Cancel</button>
        </form>
    </div>
</x-layouts.guest>
