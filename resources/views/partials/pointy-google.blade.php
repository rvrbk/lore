@if($googleConfigured)
    <section class="mt-5 border border-zinc-800 bg-zinc-900 p-3 text-sm">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-400">Google Calendar</h2>
        @error('google')<p class="mt-2 text-red-400">{{ $message }}</p>@enderror
        @if($google?->needs_attention)
            <p class="mt-2 text-amber-400">The connection needs attention: the last call to Google failed, so check your calendar and reconnect if it keeps happening.</p>
        @endif
        <p class="mt-2 text-zinc-400">{{ $google ? 'Connected. New bookings of meeting types with Meet switched on go into your calendar, each with its own Meet link.' : 'Connect to give every booking its own Meet link and put it in your calendar.' }}</p>
        <div class="mt-3 flex gap-4">
            @if(! $google || $google->needs_attention)
                <form method="POST" action="{{ route('pointy.google.connect') }}">@csrf<button class="text-indigo-400 hover:underline">{{ $google ? 'Reconnect' : 'Connect Google Calendar' }}</button></form>
            @endif
            @if($google)
                <form method="POST" action="{{ route('pointy.google.disconnect') }}">@csrf @method('DELETE')<button class="text-red-400 hover:underline">Disconnect</button></form>
            @endif
        </div>
    </section>
@endif
