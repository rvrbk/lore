<h4 class="mt-3 text-xs font-semibold uppercase tracking-wide text-zinc-400">{{ $heading }}</h4>
@forelse($rows as $row)
    <p class="flex justify-between text-sm"><span>{{ $row['code'] }} {{ $row['name'] }}</span><span>€ {{ \App\Services\Bookkeeping\Money::format($row['amount']) }}</span></p>
@empty
    <p class="text-sm text-zinc-500">Nothing.</p>
@endforelse
