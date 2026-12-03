<x-layouts.app title="Bookkeeping">
    @include('bookkeeping.nav')

    @php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <form method="GET" class="mt-4 flex flex-wrap gap-2">
        <input name="year" type="number" value="{{ $filters['year'] ?? '' }}" placeholder="Year" aria-label="Year" class="{{ $input }} w-24">
        <select name="quarter" aria-label="Quarter" class="{{ $input }}">
            <option value="">All quarters</option>
            @foreach([1, 2, 3, 4] as $q)<option value="{{ $q }}" @selected(($filters['quarter'] ?? null) == $q)>Q{{ $q }}</option>@endforeach
        </select>
        <select name="account" aria-label="Account" class="{{ $input }}">
            <option value="">All accounts</option>
            @foreach($accounts as $account)<option value="{{ $account->code }}" @selected(($filters['account'] ?? null) === $account->code)>{{ $account->code }} {{ $account->name }}</option>@endforeach
        </select>
        <input name="party" value="{{ $filters['party'] ?? '' }}" placeholder="Client or supplier" aria-label="Client or supplier" class="{{ $input }}">
        @isset($filters['box'])<input type="hidden" name="box" value="{{ $filters['box'] }}"><span class="py-1.5 text-sm">Box {{ $filters['box'] }}</span>@endisset
        <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="reversed" value="1" @checked($filters['reversed'] ?? false)> Show deleted</label>
        <button class="{{ $input }}">Filter</button>
    </form>

    <div class="mt-4 overflow-x-auto rounded-lg border border-zinc-800 bg-zinc-900">
        <table class="w-full text-sm">
            <thead class="text-left text-zinc-400">
                <tr><th class="p-2">No.</th><th class="p-2">Date</th><th class="p-2">Description</th><th class="p-2">Who</th><th class="p-2 text-right">Amount</th></tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr class="border-t border-zinc-800 {{ $entry->reversal || $entry->reverses_id ? 'text-zinc-500' : '' }}">
                        <td class="p-2 whitespace-nowrap">{{ $entry->year }}-{{ str_pad($entry->number, 4, '0', STR_PAD_LEFT) }}</td>
                        <td class="p-2 whitespace-nowrap">{{ $entry->date->format('d-m-Y') }}</td>
                        <td class="p-2"><a href="{{ route('bookkeeping.show', $entry) }}" class="hover:underline">{{ $entry->description }}</a>@if($entry->reversal) (reversed)@endif</td>
                        <td class="p-2">{{ $entry->counterparty }}</td>
                        <td class="p-2 text-right whitespace-nowrap">€ {{ \App\Services\Bookkeeping\Money::format($entry->lines->sum('debit')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-zinc-400">No entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $entries->links() }}</div>
</x-layouts.app>
