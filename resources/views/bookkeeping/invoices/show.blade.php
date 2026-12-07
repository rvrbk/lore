@php
    $money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents);
    $kind = $invoice->isCreditNote() ? 'Credit note' : 'Invoice';
    $title = $invoice->isDraft() ? 'Draft invoice' : $kind.' '.$invoice->number;
    $button = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
    $primary = 'rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700';
    $sign = $invoice->sign();
@endphp
<x-layouts.app :title="$title">
    @include('bookkeeping.nav')

    <div class="mt-6 flex flex-wrap items-center gap-2">
        <h2 class="mr-auto text-lg font-semibold">{{ $title }}</h2>
        <a href="{{ route('bookkeeping.invoices.pdf', $invoice) }}" class="{{ $primary }}">Export PDF</a>
        <details class="relative text-sm">
            <summary class="cursor-pointer list-none rounded-md border border-zinc-700 px-3 py-1.5 hover:bg-zinc-800">Other brand ▾</summary>
            <div class="absolute right-0 z-10 mt-1 w-44 rounded border border-zinc-700 bg-zinc-900 py-1 shadow-lg">
                @foreach(\App\Support\PdfStyle::cases() as $style)
                    <a href="{{ route('bookkeeping.invoices.pdf', [$invoice, 'style' => $style->value]) }}" class="block px-3 py-1.5 hover:bg-zinc-800">{{ $style->label() }}</a>
                @endforeach
            </div>
        </details>
    </div>
    <p class="mt-1 text-sm text-zinc-400">
        {{ $invoice->status() }} · {{ $invoice->client->name }} · {{ $invoice->brand->label() }} · dated {{ $invoice->date->format('d-m-Y') }}
        @unless($invoice->isCreditNote()) · due {{ $invoice->due_on->format('d-m-Y') }} @endunless
    </p>
    @if($invoice->credits)<p class="mt-2 text-sm">Credits <a class="underline" href="{{ route('bookkeeping.invoices.show', $invoice->credits) }}">invoice {{ $invoice->credits->number }}</a>.</p>@endif
    @if($invoice->creditNote)<p class="mt-2 text-sm">Credited by <a class="underline" href="{{ route('bookkeeping.invoices.show', $invoice->creditNote) }}">credit note {{ $invoice->creditNote->number }}</a>.</p>@endif
    @if($invoice->journalEntry)<p class="mt-2 text-sm"><a class="underline" href="{{ route('bookkeeping.show', $invoice->journalEntry) }}">Booked in Bookkeeping</a></p>@endif

    @if($missing)
        <div class="mt-3 rounded-lg border border-amber-500/40 p-3 text-sm">
            <p>Fill these in before issuing. A Dutch invoice needs them.</p>
            <ul class="mt-1 list-disc pl-5">@foreach($missing as $item)<li>{{ $item }}</li>@endforeach</ul>
            <p class="mt-2"><a class="underline" href="{{ route('company.show') }}">Company details</a> · <a class="underline" href="{{ route('clients.index') }}">Clients</a></p>
        </div>
    @endif

    <table class="mt-4 w-full max-w-2xl rounded-lg border border-zinc-800 bg-zinc-900 text-sm">
        <thead class="text-left text-zinc-400"><tr><th class="p-2">Description</th><th class="p-2 text-right">Qty</th><th class="p-2 text-right">Price</th><th class="p-2 text-right">Amount</th></tr></thead>
        <tbody>
            @foreach($invoice->lines as $line)
                <tr class="border-t border-zinc-800">
                    <td class="p-2">{{ $line['description'] }}</td>
                    <td class="p-2 text-right">{{ $money($line['quantity']) }}</td>
                    <td class="p-2 text-right">{{ $money($line['unit_price']) }}</td>
                    <td class="p-2 text-right">{{ $money($sign * \App\Models\Invoice::lineAmount($line)) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="border-t border-zinc-800"><td class="p-2 text-right" colspan="3">Excluding BTW</td><td class="p-2 text-right">€ {{ $money($sign * $invoice->net()) }}</td></tr>
            <tr><td class="p-2 text-right" colspan="3">BTW {{ rtrim(rtrim($money($invoice->vatRate()), '0'), ',') }}%</td><td class="p-2 text-right">€ {{ $money($sign * $invoice->vat()) }}</td></tr>
            <tr class="font-semibold"><td class="p-2 text-right" colspan="3">Total</td><td class="p-2 text-right">€ {{ $money($invoice->total()) }}</td></tr>
        </tfoot>
    </table>

    @if($invoice->isForeignCurrency())
        <p class="mt-2 max-w-2xl text-sm">
            The client is billed <strong>{{ $invoice->billedAmount($invoice->billedTotal()) }}</strong>, at 1 EUR = {{ $invoice->exchangeRateText() }} {{ $invoice->currency }} (ECB, {{ $invoice->exchange_rate_date->format('d-m-Y') }}). Your books use the euro amounts above.
            @if($invoice->isDraft()) The rate is looked up again when you issue. @elseif(! $invoice->isCreditNote()) “Mark as paid” books exactly € {{ $money($invoice->total()) }}, so book any exchange difference separately. @endif
        </p>
    @endif

    @if($invoice->isDraft())
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('bookkeeping.invoices.issue', $invoice) }}" onsubmit="return confirm('Issue this invoice? It gets a number, is booked as income and cannot be edited afterwards.')">
                @csrf
                <button class="{{ $primary }}" @disabled($missing)>Issue and book</button>
            </form>
            <a href="{{ route('bookkeeping.invoices.edit', $invoice) }}" class="{{ $button }}">Edit</a>
            <form method="POST" action="{{ route('bookkeeping.invoices.destroy', $invoice) }}" onsubmit="return confirm('Delete this draft?')">
                @csrf
                <button class="{{ $button }}">Delete draft</button>
            </form>
        </div>
    @elseif(! $invoice->isCreditNote() && ! $invoice->creditNote && ! $invoice->isPaid())
        <form method="POST" action="{{ route('bookkeeping.invoices.paid', $invoice) }}" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
            @csrf
            <input type="date" name="date" value="{{ today()->toDateString() }}" aria-label="Payment date" class="{{ $button }}">
            <select name="paid" aria-label="Paid with" class="{{ $button }}">
                <option value="bank">Business bank account</option>
                <option value="private">Private money</option>
            </select>
            <button class="{{ $primary }}">Mark as paid</button>
        </form>
        <form method="POST" action="{{ route('bookkeeping.invoices.credit', $invoice) }}" class="mt-3" onsubmit="return confirm('Credit this invoice? Its booking is reversed and a credit note is issued.')">
            @csrf
            <button class="{{ $button }}">Credit invoice</button>
        </form>
    @endif
</x-layouts.app>
