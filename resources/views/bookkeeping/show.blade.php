@php($money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents))
<x-layouts.app :title="'Entry '.$reference">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">{{ $reference }} · {{ $entry->description }}</h2>
    <p class="mt-1 text-sm text-zinc-400">
        {{ $entry->date->format('d-m-Y') }}
        @if($entry->counterparty) · {{ $entry->counterparty }} {{ $entry->country }} {{ $entry->vat_number }} @endif
        @if($entry->invoice_number) · invoice {{ $entry->invoice_number }} @endif
        @if($entry->treatment) · {{ \App\Services\Bookkeeping\BtwTreatment::from($entry->treatment)->label() }} @endif
    </p>
    @if($invoice)<p class="mt-2 text-sm"><a class="underline" href="{{ route('bookkeeping.invoices.show', $invoice) }}">{{ $invoice->isCreditNote() ? 'Credit note' : 'Invoice' }} {{ $invoice->number }}</a></p>@endif
    @if($entry->reverses)<p class="mt-2 text-sm">Reverses <a class="underline" href="{{ route('bookkeeping.show', $entry->reverses) }}">an earlier entry</a>.</p>@endif
    @if($entry->reversal)<p class="mt-2 text-sm">Reversed by <a class="underline" href="{{ route('bookkeeping.show', $entry->reversal) }}">a later entry</a>.</p>@endif
    @if($entry->settles)<p class="mt-2 text-sm">Pays <a class="underline" href="{{ route('bookkeeping.show', $entry->settles) }}">this entry</a>.</p>@endif
    @foreach($entry->settlements as $payment)<p class="mt-2 text-sm"><a class="underline" href="{{ route('bookkeeping.show', $payment) }}">Payment on {{ $payment->date->format('d-m-Y') }}</a>@if($payment->reversal) (reversed)@endif</p>@endforeach

    <table class="mt-4 w-full max-w-2xl rounded-lg border border-zinc-800 bg-zinc-900 text-sm">
        <thead class="text-left text-zinc-400"><tr><th class="p-2">Account</th><th class="p-2">Box</th><th class="p-2 text-right">Debit</th><th class="p-2 text-right">Credit</th></tr></thead>
        <tbody>
            @foreach($entry->lines as $line)
                <tr class="border-t border-zinc-800">
                    <td class="p-2">{{ $line->account->code }} {{ $line->account->name }}</td>
                    <td class="p-2">{{ $line->box }}</td>
                    <td class="p-2 text-right">{{ $line->debit ? $money($line->debit) : '' }}</td>
                    <td class="p-2 text-right">{{ $line->credit ? $money($line->credit) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="mt-6 text-sm font-semibold">Receipts and invoices</h3>
    <ul class="mt-1 text-sm">
        @forelse($entry->attachments as $attachment)
            <li><a class="underline" href="{{ route('bookkeeping.attachments.show', $attachment) }}" target="_blank" rel="noopener">{{ $attachment->original_name }}</a></li>
        @empty
            <li class="text-zinc-500">None yet.</li>
        @endforelse
    </ul>
    <form method="POST" action="{{ route('bookkeeping.attachments.store', $entry) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        @csrf
        <input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.webp" required aria-label="Receipt file">
        <button class="rounded-md border border-zinc-700 px-3 py-1.5">Attach</button>
        <span class="text-zinc-500">PDF or image. Cannot be removed afterwards.</span>
    </form>

    @if($open)
        <form method="POST" action="{{ route('bookkeeping.settle', $entry) }}" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
            @csrf
            <span>€ {{ $money($open[1]) }} is open.</span>
            <input type="date" name="date" value="{{ today()->toDateString() }}" aria-label="Payment date" class="rounded-md border border-zinc-700 px-3 py-1.5">
            <select name="paid" aria-label="Paid with" class="rounded-md border border-zinc-700 px-3 py-1.5">
                <option value="bank">Business bank account</option>
                <option value="private">Private money</option>
            </select>
            <button class="rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700">Mark as paid</button>
        </form>
    @endif

    @if(! $entry->reversal && ! $entry->reverses_id && ! $invoice)
        <div class="mt-4 flex flex-wrap gap-2">
            @unless($entry->settles_id)
                <a href="{{ route('bookkeeping.edit', $entry) }}" class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm">Edit</a>
            @endunless
            <form method="POST" action="{{ route('bookkeeping.reverse', $entry) }}" onsubmit="return confirm('Delete this entry? It is reversed and hidden from the list; the records keep both.')">
                @csrf
                <button class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm">Delete</button>
            </form>
        </div>
    @endif
</x-layouts.app>
