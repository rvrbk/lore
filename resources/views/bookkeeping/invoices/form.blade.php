@php
    $title = $invoice->exists ? 'Edit draft invoice' : 'New invoice';
    $input = 'w-full rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
    $typed = fn (?int $hundredths) => $hundredths === null ? '' : \App\Services\Bookkeeping\Money::format($hundredths);
    $lines = old('lines') ?? array_map(fn (array $line) => ['description' => $line['description'], 'quantity' => $typed($line['quantity']), 'unit_price' => $typed($line['unit_price'])], $invoice->lines);
    $rows = max(6, count($lines) + 3);
@endphp
<x-layouts.app :title="$title">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">{{ $title }}</h2>

    <form method="POST" action="{{ $invoice->exists ? route('bookkeeping.invoices.update', $invoice) : route('bookkeeping.invoices.store') }}" class="mt-3 grid max-w-3xl gap-3 sm:grid-cols-2">
        @csrf
        @if($invoice->hours_fingerprint || old('hours_fingerprint'))
            <input type="hidden" name="hours_until" value="{{ old('hours_until', $invoice->hours_until?->toDateString()) }}">
            <input type="hidden" name="hours_fingerprint" value="{{ old('hours_fingerprint', $invoice->hours_fingerprint) }}">
            <p class="text-sm text-zinc-400 sm:col-span-2">Issuing this invoice marks the hours as billed.</p>
        @endif

        <label class="text-sm">Client
            <select name="client_id" required class="{{ $input }}">
                <option value=""></option>
                @foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', $invoice->client_id) == $client->id)>{{ $client->name }}</option>@endforeach
            </select>
            <a href="{{ route('clients.index') }}" class="text-xs text-zinc-400 underline">Add or edit clients and their addresses</a>
        </label>
        <label class="text-sm">Brand (PDF template)
            <select name="brand" class="{{ $input }}">
                @foreach(\App\Support\PdfStyle::cases() as $style)<option value="{{ $style->value }}" @selected(old('brand', $invoice->brand->value) === $style->value)>{{ $style->label() }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm">Invoice date
            <input type="date" name="date" value="{{ old('date', $invoice->date->toDateString()) }}" min="{{ config('bookkeeping.start_date') }}" required class="{{ $input }}">
        </label>
        <label class="text-sm">Due date
            <input type="date" name="due_on" value="{{ old('due_on', $invoice->due_on->toDateString()) }}" required class="{{ $input }}">
        </label>
        <label class="text-sm">Date of supply
            <input type="date" name="supplied_on" value="{{ old('supplied_on', $invoice->supplied_on->toDateString()) }}" required class="{{ $input }}">
        </label>
        <label class="text-sm">Their reference (optional)
            <input name="reference" value="{{ old('reference', $invoice->reference) }}" maxlength="100" class="{{ $input }}">
        </label>

        <label class="text-sm sm:col-span-2">Currency on the invoice
            <select name="currency" class="{{ $input }}">
                <option value="">Automatic: euros for clients in a euro country, US dollars for others</option>
                @foreach(\App\Models\Invoice::CURRENCIES as $code => $label)<option value="{{ $code }}" @selected(old('currency', $invoice->currency) === $code)>{{ $label }}</option>@endforeach
            </select>
            <span class="text-xs text-zinc-400">Type prices in euros either way. A dollar invoice converts them at the European Central Bank rate of the invoice date.</span>
        </label>

        <fieldset class="sm:col-span-2">
            <legend class="text-sm">Lines (prices excluding BTW; an empty quantity counts as 1)</legend>
            @for($i = 0; $i < $rows; $i++)
                <div class="mt-2 grid grid-cols-[1fr_6rem_8rem] gap-2">
                    <input name="lines[{{ $i }}][description]" value="{{ data_get($lines, "$i.description") }}" maxlength="200" placeholder="Description" aria-label="Description, line {{ $i + 1 }}" class="{{ $input }}">
                    <input name="lines[{{ $i }}][quantity]" value="{{ data_get($lines, "$i.quantity") }}" inputmode="decimal" placeholder="Qty" aria-label="Quantity, line {{ $i + 1 }}" class="{{ $input }}">
                    <input name="lines[{{ $i }}][unit_price]" value="{{ data_get($lines, "$i.unit_price") }}" inputmode="decimal" placeholder="Price €" aria-label="Unit price, line {{ $i + 1 }}" class="{{ $input }}">
                </div>
            @endfor
        </fieldset>

        <label class="text-sm sm:col-span-2">BTW treatment
            <select name="treatment" class="{{ $input }}">
                @foreach(\App\Services\Bookkeeping\BtwTreatment::sales() as $treatment)<option value="{{ $treatment->value }}" @selected(old('treatment', $invoice->treatment) === $treatment->value)>{{ $treatment->label() }}</option>@endforeach
            </select>
        </label>
        <label class="flex items-center gap-1.5 text-sm sm:col-span-2">
            <input type="checkbox" name="reverse_charged" value="1" @checked(old('reverse_charged', $invoice->reverse_charged))>
            BTW is reverse charged (only for “Netherlands, 0% or BTW reverse charged”)
        </label>
        <label class="text-sm">Kind of supply
            <select name="supply" class="{{ $input }}">
                <option value="">Not needed</option>
                @foreach(\App\Services\Bookkeeping\Bookings::SUPPLIES as $key => $label)<option value="{{ $key }}" @selected(old('supply', $invoice->supply) === $key)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm">Their BTW rate % (one-stop shop only)
            <input name="foreign_rate" value="{{ old('foreign_rate', $typed($invoice->foreign_rate)) }}" inputmode="decimal" class="{{ $input }}">
        </label>
        <label class="text-sm">Income category
            <select name="category" class="{{ $input }}">
                @foreach($categories as $account)<option value="{{ $account->code }}" @selected(old('category', $invoice->category) === $account->code)>{{ $account->name }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm sm:col-span-2">Note on the invoice (optional)
            <textarea name="notes" rows="3" maxlength="2000" class="{{ $input }}">{{ old('notes', $invoice->notes) }}</textarea>
        </label>
        <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save draft</button></div>
    </form>
</x-layouts.app>
