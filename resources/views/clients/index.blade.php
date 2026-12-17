<x-layouts.app title="Clients">
    <h1 class="text-2xl font-semibold">Clients</h1>
    @if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @if($errors->any())
        <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif
    @php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <p class="mt-4 text-sm text-zinc-400">Clients are shared by everyone in your workspace; each one is kept by the member who added it. A new rate applies to hours logged from now on. Country and BTW number fill in the income form. Invoices need the address and country.</p>

    @foreach([null, ...$clients] as $client)
        <form method="POST" action="{{ $client ? route('clients.update', $client) : route('clients.store') }}" class="mt-2 flex flex-wrap items-center gap-2 border-b border-zinc-800 pb-3 text-sm">
            @csrf
            @if($client) @method('PUT') @endif
            <input name="name" value="{{ $client?->name }}" required maxlength="200" placeholder="New client" aria-label="Name" class="{{ $input }}">
            <input name="rate" value="{{ $client ? \App\Services\Bookkeeping\Money::format($client->rate) : '' }}" required inputmode="decimal" placeholder="Rate per hour €" aria-label="Rate per hour" class="{{ $input }} w-36">
            <div class="relative">
                <select name="country" aria-label="Country" data-searchable class="{{ $input }} w-44">
                    <option value="">Country</option>
                    {{-- A stored code that is not in the list stays selectable, so saving the row does not drop it. --}}
                    @foreach(config('countries') + array_filter([$client?->country => $client?->country]) as $code => $countryName)
                        <option value="{{ $code }}" @selected($code === $client?->country)>{{ $countryName }}</option>
                    @endforeach
                </select>
            </div>
            <input name="vat_number" value="{{ $client?->vat_number }}" maxlength="20" placeholder="BTW number" aria-label="BTW number" class="{{ $input }}">
            <input name="street" value="{{ $client?->street }}" maxlength="200" placeholder="Street and number" aria-label="Street and number" class="{{ $input }}">
            <input name="postal_code" value="{{ $client?->postal_code }}" maxlength="20" placeholder="Postal code" aria-label="Postal code" class="{{ $input }} w-28">
            <input name="city" value="{{ $client?->city }}" maxlength="200" placeholder="City" aria-label="City" class="{{ $input }}">
            <input name="email" type="email" value="{{ $client?->email }}" maxlength="200" placeholder="Email" aria-label="Email" class="{{ $input }}">
            @if($client)
                <span class="text-zinc-500" title="The member who added this client">by {{ $client->user?->username ?? 'a removed account' }}</span>
                <label class="flex items-center gap-1.5"><input type="checkbox" name="archived" value="1" @checked($client->archived_at)> Archived</label>
            @endif
            <button class="{{ $client ? $input : 'rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700' }}">{{ $client ? 'Save' : 'Add client' }}</button>
        </form>
        @if($client && ($client->contact || $contacts->isNotEmpty()))
            <form method="POST" action="{{ route('clients.contact', $client) }}" class="-mt-1 flex flex-wrap items-center gap-2 text-sm">
                @csrf
                @if($client->contact)
                    <span class="text-zinc-400">Contact:</span> <a href="{{ route('contacts.show', $client->contact) }}" class="underline">{{ $client->contact->name }}</a>
                    <input type="hidden" name="contact_id" value="">
                    <button class="{{ $input }}">Unlink</button>
                @else
                    <select name="contact_id" required aria-label="Contact" class="{{ $input }}"><option value="">Link a contact</option>@foreach($contacts as $contact)<option value="{{ $contact->id }}">{{ $contact->name }}@if($contact->company) · {{ $contact->company }}@endif</option>@endforeach</select>
                    <button class="{{ $input }}">Link contact</button>
                @endif
            </form>
        @endif
    @endforeach
</x-layouts.app>
