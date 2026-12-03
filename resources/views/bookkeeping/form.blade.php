@php
    $title = $editing ? 'Edit entry' : ['income' => 'Add income', 'expense' => 'Add expense', 'journal' => 'Journal entry'][$type];
    $val = fn (string $key, mixed $default = '') => old($key, $values[$key] ?? $default);
    $input = 'w-full rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
    $sale = $type === 'income';
    $treatments = $sale ? \App\Services\Bookkeeping\BtwTreatment::sales() : \App\Services\Bookkeeping\BtwTreatment::purchases();
    $categories = $accounts->filter(fn ($a) => $sale ? $a->type === 'income' : ($a->type === 'expense' || $a->code === '0100'));
@endphp
<x-layouts.app :title="$title">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">{{ $title }}</h2>

    <form method="POST" action="{{ $editing ? route('bookkeeping.update', $editing) : route('bookkeeping.store') }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" data-btw-form>
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="request_key" value="{{ $requestKey }}">
        @if($hours)
            <input type="hidden" name="hours_client" value="{{ $hours['client'] }}">
            <input type="hidden" name="hours_until" value="{{ $hours['until'] }}">
            <input type="hidden" name="hours_fingerprint" value="{{ old('hours_fingerprint', $hours['fingerprint']) }}">
            <p class="text-sm text-zinc-400 sm:col-span-2">Saving marks these hours as billed. You may change the amount.</p>
        @endif

        <label class="text-sm">Date
            <input type="date" name="date" value="{{ $val('date', today()->toDateString()) }}" min="{{ config('bookkeeping.start_date') }}" required class="{{ $input }}">
        </label>
        <label class="text-sm">Description
            <input name="description" value="{{ $val('description') }}" required maxlength="200" class="{{ $input }}">
        </label>

        @if($type === 'journal')
            <div class="sm:col-span-2">
                <p class="text-sm text-zinc-400">For opening balances, transfers, private money, tax payments and depreciation. Debit and credit must be equal.</p>
                @for($i = 0; $i < $rows; $i++)
                    <div class="mt-2 grid grid-cols-[1fr_8rem_8rem] gap-2">
                        <select name="lines[{{ $i }}][account]" aria-label="Account" class="{{ $input }}">
                            <option value=""></option>
                            @foreach($accounts as $account)<option value="{{ $account->code }}" @selected($val("lines.$i.account", data_get($values, "lines.$i.account")) === $account->code)>{{ $account->code }} {{ $account->name }}</option>@endforeach
                        </select>
                        <input name="lines[{{ $i }}][debit]" value="{{ old("lines.$i.debit", data_get($values, "lines.$i.debit")) }}" placeholder="Debit" inputmode="decimal" class="{{ $input }}">
                        <input name="lines[{{ $i }}][credit]" value="{{ old("lines.$i.credit", data_get($values, "lines.$i.credit")) }}" placeholder="Credit" inputmode="decimal" class="{{ $input }}">
                    </div>
                @endfor
            </div>
        @else
            <label class="text-sm">{{ $sale ? 'Client' : 'Supplier' }}
                <input name="counterparty" value="{{ $val('counterparty') }}" required maxlength="200" class="{{ $input }}">
            </label>
            <label class="text-sm">Country (two letters)
                <input name="country" value="{{ $val('country', 'NL') }}" maxlength="2" class="{{ $input }}">
            </label>
            <label class="text-sm sm:col-span-2">BTW treatment
                <select name="treatment" class="{{ $input }}">
                    @foreach($treatments as $treatment)<option value="{{ $treatment->value }}" data-btw-rate="{{ $treatment->formRate() }}" @selected($val('treatment') === $treatment->value)>{{ $treatment->label() }}</option>@endforeach
                </select>
            </label>
            @if($sale)
                <div class="flex items-start gap-2 text-sm sm:col-span-2">
                    <span class="text-zinc-400">One-stop shop</span>
                    @include('bookkeeping.oss-help')
                </div>
                <details class="text-sm text-zinc-400 sm:col-span-2">
                    <summary class="cursor-pointer">Which one for private customers and for dates?</summary>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>Most services to individuals: Dutch BTW, wherever they live.</li>
                        <li>Digital services and goods to individuals in other EU countries: Dutch BTW up to € 10.000 a year for all those countries together. Above that, their country’s BTW through the one-stop shop. Fill in the kind of supply so Lore can keep count.</li>
                        <li>Some services to individuals outside the EU, such as advice or digital services, may not be taxed in the Netherlands. This is not confirmed: check it before choosing “no Dutch BTW”.</li>
                        <li>Services to EU businesses count in the period you delivered them; goods count by invoice date.</li>
                    </ul>
                </details>
                <p class="text-sm text-zinc-400 sm:col-span-2">Digital and distance sales to EU individuals in {{ today()->year }}: € {{ \App\Services\Bookkeeping\Money::format($distanceSales) }} of € 10.000. Only sales with a kind of supply filled in are counted.</p>
                <label class="text-sm">Kind of supply
                    <select name="supply" class="{{ $input }}">
                        <option value="">Not needed</option>
                        @foreach(\App\Services\Bookkeeping\Bookings::SUPPLIES as $key => $label)<option value="{{ $key }}" @selected($val('supply') === $key)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm">Their BTW rate % (one-stop shop only)
                    <input name="foreign_rate" value="{{ $val('foreign_rate') }}" inputmode="decimal" class="{{ $input }}">
                </label>
            @endif
            <label class="text-sm">{{ $sale ? 'Client' : 'Supplier' }} BTW number
                <input name="vat_number" value="{{ $val('vat_number') }}" maxlength="20" class="{{ $input }}">
            </label>
            <label class="text-sm">Invoice number{{ $sale ? ' (empty for the next one)' : '' }}
                <input name="invoice_number" value="{{ $val('invoice_number') }}" maxlength="60" @if($sale) placeholder="{{ $nextInvoiceNumber }}" @endif class="{{ $input }}">
            </label>
            <label class="text-sm">Amount excluding BTW (€)
                <input name="amount" value="{{ $val('amount') }}" required inputmode="decimal" class="{{ $input }}">
            </label>
            <label class="text-sm">BTW amount (€, empty to calculate)
                <input name="btw" value="{{ $val('btw') }}" inputmode="decimal" class="{{ $input }}">
            </label>
            @unless($sale)
                <label class="text-sm">BTW rate
                    <select name="rate" class="{{ $input }}">
                        @foreach([21, 9] as $rate)<option value="{{ $rate }}" @selected($val('rate', 21) == $rate)>{{ $rate }}%</option>@endforeach
                    </select>
                </label>
            @endunless
            <label class="text-sm">Category
                <select name="category" class="{{ $input }}">
                    @foreach($categories as $account)<option value="{{ $account->code }}" @selected($val('category') === $account->code)>{{ $account->name }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm">Payment
                <select name="paid" class="{{ $input }}">
                    @foreach(['bank' => 'Business bank account', 'private' => 'Private money', 'unpaid' => 'Not paid yet'] as $key => $label)<option value="{{ $key }}" @selected($val('paid', 'bank') === $key)>{{ $label }}</option>@endforeach
                </select>
            </label>
        @endif

        @if($type !== 'journal')<p class="text-sm font-medium sm:col-span-2" data-btw-total aria-live="polite"></p>@endif
        <p class="text-sm text-zinc-400 sm:col-span-2">{{ $editing ? 'Saving reverses the old entry and books this one. Both stay in the records; receipts go along.' : 'You can edit or delete it later. Lore keeps the old version in the records.' }}</p>
        <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Save changes' : 'Book' }}</button></div>
    </form>
</x-layouts.app>
