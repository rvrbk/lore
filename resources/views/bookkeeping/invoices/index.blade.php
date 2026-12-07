<x-layouts.app title="Invoices">
    @include('bookkeeping.nav')

    <div class="mt-4 overflow-x-auto rounded-lg border border-zinc-800 bg-zinc-900">
        <table class="w-full text-sm">
            <thead class="text-left text-zinc-400">
                <tr><th class="p-2">Number</th><th class="p-2">Date</th><th class="p-2">Client</th><th class="p-2">Brand</th><th class="p-2">Status</th><th class="p-2 text-right">Total</th></tr>
            </thead>
            <tbody>
                @forelse($invoices as $invoice)
                    <tr class="border-t border-zinc-800">
                        <td class="p-2 whitespace-nowrap"><a href="{{ route('bookkeeping.invoices.show', $invoice) }}" class="underline">{{ $invoice->number ?? 'Draft' }}</a></td>
                        <td class="p-2 whitespace-nowrap">{{ $invoice->date->format('d-m-Y') }}</td>
                        <td class="p-2">{{ $invoice->client->name }}</td>
                        <td class="p-2">{{ $invoice->brand->label() }}</td>
                        <td class="p-2 whitespace-nowrap {{ $invoice->status() === 'Overdue' ? 'text-red-400' : '' }}">{{ $invoice->status() }}</td>
                        <td class="p-2 text-right whitespace-nowrap">€ {{ \App\Services\Bookkeeping\Money::format($invoice->total()) }}@if($invoice->isForeignCurrency())<span class="block text-xs text-zinc-400">{{ $invoice->billedAmount($invoice->billedTotal()) }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-3 text-zinc-400">No invoices yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $invoices->links() }}</div>
</x-layouts.app>
