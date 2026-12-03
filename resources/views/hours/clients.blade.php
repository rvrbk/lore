<x-layouts.app title="Clients">
    @include('hours.nav')
    @php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <p class="mt-4 text-sm text-zinc-400">A new rate applies to hours logged from now on. Country and BTW number fill in the income form.</p>

    @foreach([null, ...$clients] as $client)
        <form method="POST" action="{{ $client ? route('hours.clients.update', $client) : route('hours.clients.store') }}" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            @csrf
            @if($client) @method('PUT') @endif
            <input name="name" value="{{ $client?->name }}" required maxlength="200" placeholder="New client" aria-label="Name" class="{{ $input }}">
            <input name="rate" value="{{ $client ? \App\Services\Bookkeeping\Money::format($client->rate) : '' }}" required inputmode="decimal" placeholder="Rate per hour €" aria-label="Rate per hour" class="{{ $input }} w-36">
            <input name="country" value="{{ $client?->country }}" maxlength="2" placeholder="Country" aria-label="Country" class="{{ $input }} w-24">
            <input name="vat_number" value="{{ $client?->vat_number }}" maxlength="20" placeholder="BTW number" aria-label="BTW number" class="{{ $input }}">
            @if($client)
                <label class="flex items-center gap-1.5"><input type="checkbox" name="archived" value="1" @checked($client->archived_at)> Archived</label>
            @endif
            <button class="{{ $client ? $input : 'rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700' }}">{{ $client ? 'Save' : 'Add client' }}</button>
        </form>
    @endforeach
</x-layouts.app>
