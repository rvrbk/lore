<x-layouts.app title="Pointy">
    <h1 class="text-2xl font-semibold">Pointy</h1>
    <p class="mt-2 text-sm text-zinc-400">Share a link, let people book a free slot in their own time zone. Confirmations go out from {{ config('services.pointy.from') }}.</p>

    @include('partials.pointy-google')

    <section class="mt-8">
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-400">Meeting types</h2>
        <p class="mb-3 text-xs text-zinc-500">Each meeting type has its own link, hours, days off and booking rules. Open Edit to change them.</p>
        @forelse($types as $type)
            <div class="mb-3 border border-zinc-800 bg-zinc-900 p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-medium text-zinc-100">{{ $type->name }}</span>
                        <span class="ml-2 text-xs text-zinc-500">{{ $type->duration_minutes }} min · {{ $type->start_time }}–{{ $type->end_time }} {{ str_replace('_', ' ', $type->timezone) }}@unless($type->is_active) · paused @endunless</span>
                    </div>
                    <a href="{{ route('pointy.show', $type->slug) }}" target="_blank" rel="noopener" class="text-sm text-indigo-400 hover:underline">{{ route('pointy.show', $type->slug) }}</a>
                </div>
                <details class="mt-3 border-t border-zinc-800 pt-3">
                    <summary class="cursor-pointer text-xs text-zinc-400">Edit · {{ $type->bookings_count }} upcoming</summary>
                    <div class="mt-3">@include('partials.pointy-type-form', ['type' => $type])</div>
                    @foreach($type->exceptions as $exception)
                        <form id="exception-remove-{{ $exception->id }}" method="POST" action="{{ route('pointy.exceptions.destroy', $exception) }}">@csrf @method('DELETE')</form>
                    @endforeach
                    <form id="exception-add-{{ $type->id }}" method="POST" action="{{ route('pointy.exceptions.store', $type) }}">@csrf</form>
                    <form method="POST" action="{{ route('pointy.types.destroy', $type) }}" class="mt-3" onsubmit="return confirm('Delete {{ e($type->name) }} and all its bookings?')">@csrf @method('DELETE')<button class="text-xs text-red-400 hover:underline">Delete this meeting type</button></form>
                </details>
            </div>
        @empty
            <p class="text-sm text-zinc-400">No meeting types yet. Add the first one below.</p>
        @endforelse
        <details class="border border-zinc-800 bg-zinc-900 p-3">
            <summary class="cursor-pointer text-sm font-medium">Add a meeting type</summary>
            <div class="mt-3">@include('partials.pointy-type-form', ['type' => null])</div>
        </details>
    </section>


    <section class="mt-8">
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-400">Bookings</h2>
    @php($activeTypes = $types->where('is_active', true))
    @if($activeTypes->isNotEmpty())
        <div class="mb-4 border border-zinc-800 bg-zinc-900 p-3">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-zinc-400">Send a booking request</h3>
            @include('partials.pointy-request-form', ['bookingTypes' => $activeTypes])
        </div>
    @endif

        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-400">Upcoming</h3>
        @forelse($bookings as $booking)
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2 border border-zinc-800 bg-zinc-900 p-3 text-sm">
                <div>
                    <div class="font-medium text-zinc-100">{{ $booking->guest_name }} <span class="font-normal text-zinc-500">{{ $booking->guest_email }}</span></div>
                    <div class="text-zinc-300">{{ $booking->type->name }} · {{ $booking->starts_at->copy()->setTimezone($booking->type->timezone)->format('D j M') }}, <span data-local-time="{{ $booking->starts_at->copy()->utc()->toIso8601String() }}" data-zone="{{ $booking->type->timezone }}">{{ $booking->starts_at->copy()->setTimezone($booking->type->timezone)->format('g:i A') }}</span> <span class="text-zinc-500">your time</span> · {{ $booking->starts_at->copy()->setTimezone($booking->guest_timezone)->format('D j M') }}, <span data-local-time="{{ $booking->starts_at->copy()->utc()->toIso8601String() }}" data-zone="{{ $booking->guest_timezone }}">{{ $booking->starts_at->copy()->setTimezone($booking->guest_timezone)->format('g:i A') }}</span> <span class="text-zinc-500">{{ str_replace('_', ' ', $booking->guest_timezone) }}</span></div>
                    @if($booking->meeting_url)<div class="mt-1 text-xs"><a href="{{ $booking->meeting_url }}" target="_blank" rel="noopener" class="text-indigo-400 hover:underline">Google Meet</a></div>@endif
                    @if($booking->notes)<div class="mt-1 text-xs text-zinc-400">{{ $booking->notes }}</div>@endif
                </div>
                <form method="POST" action="{{ route('pointy.bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel this booking and email {{ e($booking->guest_name) }}?')">@csrf<button class="text-xs text-red-400 hover:underline">Cancel</button></form>
            </div>
        @empty
            <p class="text-sm text-zinc-400">No upcoming bookings.</p>
        @endforelse
    </section>

    <section class="mt-8">
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-400">Websites</h2>
    @if($funnel)
        <div class="mb-6">
            <h2 class="mb-1 text-sm font-semibold uppercase tracking-wide text-zinc-400">Bookings vs traffic <span class="ml-2 normal-case">last 7 days</span></h2>
            <p class="mb-3 text-xs text-zinc-500">A Pointy site is matched to the analytics site with the same name or key, ignoring case and punctuation.</p>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($funnel as $row)
                    <li class="border border-zinc-800 bg-zinc-900 p-3 text-sm">
                        <div class="truncate font-medium text-zinc-100">{{ $row['name'] }}</div>
                        @if($row['users'] !== null)
                            <div class="mt-2">@include('partials.trend', ['values' => $row['daily_users'], 'label' => 'Daily visitors for '.$row['name']])</div>
                        @endif
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-xs text-zinc-400">
                            <div><dd class="text-xl font-semibold text-zinc-100">{{ $row['users'] === null ? '—' : number_format($row['users']) }}</dd><dt>Visitors</dt></div>
                            <div><dd class="text-xl font-semibold text-indigo-400">{{ $row['bookings'] }}</dd><dt>Bookings</dt></div>
                            <div><dd class="text-xl font-semibold text-zinc-100">{{ $row['rate'] === null ? '—' : $row['rate'].'%' }}</dd><dt>Booked</dt></div>
                        </dl>
                        @if($row['users'] === null)<p class="mt-2 text-xs text-zinc-500">No analytics site named like “{{ $row['name'] }}”.</p>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
        <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-400">Sites</h3>
        <p class="mb-3 text-xs text-zinc-500">Each website that embeds Pointy gets its own CSS. Add <code>?site=key</code> to the booking link (or iframe URL) and the pages use that site's CSS on top of the default look, whichever meeting type is shown. Hooks: body.pointy, .pointy-main, .pointy-brand, .pointy-title, .pointy-meta, .pointy-zone, .pointy-days, .pointy-day, .pointy-day-active, .pointy-slots, .pointy-slot, .pointy-form, .pointy-input, .pointy-submit, .pointy-error, .pointy-card, .pointy-join, .pointy-cancel, .pointy-link.</p>
        @foreach($sites as $site)
            <div class="mb-3 border border-zinc-800 bg-zinc-900 p-3">
                <details>
                    <summary class="cursor-pointer text-sm"><span class="font-medium text-zinc-100">{{ $site->name }}</span> <span class="ml-2 text-xs text-zinc-500">?site={{ $site->key }}</span></summary>
                    <div class="mt-3">@include('partials.pointy-site-form', ['site' => $site])</div>
                    <form method="POST" action="{{ route('pointy.sites.destroy', $site) }}" class="mt-3" onsubmit="return confirm('Delete {{ e($site->name) }}?')">@csrf @method('DELETE')<button class="text-xs text-red-400 hover:underline">Delete this site</button></form>
                </details>
            </div>
        @endforeach
        <details class="border border-zinc-800 bg-zinc-900 p-3">
            <summary class="cursor-pointer text-sm font-medium">Add a site</summary>
            <div class="mt-3">@include('partials.pointy-site-form', ['site' => null])</div>
        </details>
    </section>

</x-layouts.app>
