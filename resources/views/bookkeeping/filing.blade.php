@php($name = \App\Models\TaxPeriod::KINDS[$period->kind])
@if($period->filed_at)
    <p class="mt-2 text-sm text-emerald-400">{{ $name }} filed on {{ $period->filed_at->format('j F Y') }}. These are the figures as filed.</p>
@else
    <form method="POST" action="{{ route('bookkeeping.file', $period) }}" class="mt-2 print:hidden" onsubmit="return confirm('Have you submitted this? Marking it as filed locks the period and cannot be undone.')">
        @csrf
        <button class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm">Mark {{ $name }} as filed</button>
    </form>
@endif
