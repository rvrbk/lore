<x-layouts.app title="Hours">
    @include('hours.nav')
    @php
        $input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
        $button = 'rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700';
        $time = fn (int $minutes) => \App\Services\Hours\Duration::format($minutes);
        $money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents);
    @endphp

    <section class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-4">
        <h2 class="font-semibold">{{ $year }}: {{ $time($summary['minutes']) }} of {{ intdiv($summary['target_minutes'], 60) }} hours</h2>
        <progress class="mt-2 h-2 w-full" max="{{ $summary['target_minutes'] }}" value="{{ $summary['minutes'] }}" aria-label="Hours towards the urencriterium"></progress>
        <p class="mt-1 text-sm text-zinc-400">Client work {{ $time($summary['client_minutes']) }}, other work {{ $time($summary['other_minutes']) }}. All business work counts, also acquisition, quotes, administration and your website; only being available does not.</p>
        @if(count($summary['members']) > 1)
            <p class="mt-2 text-sm text-zinc-400">Your workspace worked {{ $time($summary['workspace_minutes']) }} in {{ $year }}: @foreach($summary['members'] as $member)<span class="mr-2">{{ $member['name'] }} {{ $time($member['minutes']) }}</span>@endforeach</p>
        @endif
        <p class="mt-2 text-sm text-zinc-400">
            @foreach($summary['months'] as $month => $minutes)<span class="mr-3 inline-block">{{ date('M', mktime(0, 0, 0, $month, 1)) }} {{ $time($minutes) }}</span>@endforeach
        </p>
        <p class="mt-2 text-sm">
            <a href="{{ route('hours.csv', $year) }}" class="mr-3 underline">Download CSV</a>
            <a href="{{ route('hours.pdf', $year) }}" class="underline">Download PDF</a>
        </p>
    </section>

    @if($summary['unbilled'])
        <h2 class="mt-6 font-semibold">Unbilled</h2>
        @foreach($summary['unbilled'] as $row)
            <form method="POST" action="{{ route('hours.bill') }}" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                @csrf
                <input type="hidden" name="client_id" value="{{ $row['client_id'] }}">
                <span class="mr-auto">{{ $row['client'] }}: {{ $time($row['minutes']) }}, € {{ $money($row['amount']) }} excl. BTW</span>
                <label>up to and including <input type="date" name="until" value="{{ today()->toDateString() }}" required class="{{ $input }}"></label>
                <button name="action" value="invoice" class="{{ $button }}">Create invoice</button>
                <button name="action" value="book" class="{{ $input }}">Book as income</button>
                <button name="action" value="mark" class="{{ $input }}" onclick="return confirm('Mark these hours as billed without booking income?')">Mark as billed</button>
            </form>
        @endforeach
    @endif

    <h2 class="mt-6 font-semibold">Log hours</h2>
    <form method="POST" action="{{ route('hours.store') }}" class="mt-2 grid max-w-2xl gap-3 sm:grid-cols-2">
        @csrf
        <input type="hidden" name="request_key" value="{{ $requestKey }}">
        @include('hours.fields', ['entry' => null])
        <div class="sm:col-span-2"><button class="{{ $button }}">Log hours</button></div>
    </form>

    <form method="GET" class="mt-6 flex flex-wrap gap-2">
        <input name="year" type="number" value="{{ $year }}" aria-label="Year" class="{{ $input }} w-24">
        <select name="month" aria-label="Month" class="{{ $input }}">
            <option value="">All months</option>
            @foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected(($filters['month'] ?? null) == $month)>{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>@endforeach
        </select>
        <select name="client" aria-label="Client" class="{{ $input }}">
            <option value="">All clients</option>
            @foreach($clients as $client)<option value="{{ $client->id }}" @selected(($filters['client'] ?? null) == $client->id)>{{ $client->name }}</option>@endforeach
        </select>
        <select name="state" aria-label="Status" class="{{ $input }}">
            <option value="">All statuses</option>
            @foreach(\App\Models\TimeEntry::STATES as $key => $label)<option value="{{ $key }}" @selected(($filters['state'] ?? null) === $key)>{{ $label }}</option>@endforeach
        </select>
        <button class="{{ $input }}">Filter</button>
    </form>

    <div class="mt-4 overflow-x-auto rounded-lg border border-zinc-800 bg-zinc-900">
        <table class="w-full text-sm">
            <thead class="text-left text-zinc-400">
                <tr><th class="p-2">Date</th><th class="p-2">Client</th><th class="p-2">Description</th><th class="p-2 text-right">Time</th><th class="p-2">Status</th><th class="p-2"></th></tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr class="border-t border-zinc-800">
                        <td class="p-2 whitespace-nowrap">{{ $entry->date->format('d-m-Y') }}</td>
                        <td class="p-2">{{ $entry->client?->name ?? '–' }}</td>
                        <td class="p-2">{{ $entry->description }}</td>
                        <td class="p-2 text-right whitespace-nowrap">{{ $time($entry->minutes) }}</td>
                        <td class="p-2 whitespace-nowrap">
                            @if($entry->state() === 'billed' && $entry->billed_externally_on === null)
                                <a href="{{ route('bookkeeping.show', $entry->journal_entry_id) }}" class="underline">Billed</a>
                            @else
                                {{ \App\Models\TimeEntry::STATES[$entry->state()] }}
                            @endif
                        </td>
                        <td class="p-2 whitespace-nowrap text-right">
                            @if($entry->billed_externally_on)
                                <form method="POST" action="{{ route('hours.unmark', $entry) }}">@csrf<button class="underline">Undo billed</button></form>
                            @elseif(! $entry->isBilled())
                                <a href="{{ route('hours.edit', $entry) }}" class="underline">Edit</a>
                                <form method="POST" action="{{ route('hours.destroy', $entry) }}" class="inline" onsubmit="return confirm('Delete these hours?')">@csrf @method('DELETE')<button class="ml-2 underline">Delete</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-3 text-zinc-400">No hours.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $entries->links() }}</div>
</x-layouts.app>
