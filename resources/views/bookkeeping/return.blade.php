@php
    $money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents);
    $labels = [
        '1a' => 'Sales taxed at 21%', '1b' => 'Sales taxed at 9%', '1e' => 'Sales at 0% or not taxed with you',
        '2a' => 'BTW reverse charged to you', '3a' => 'Exports outside the EU', '3b' => 'Supplies to EU businesses',
        '4a' => 'From outside the EU', '4b' => 'From other EU countries', '5b' => 'Input BTW (voorbelasting)',
    ];
    $previous = $quarter === 1 ? [$year - 1, 4] : [$year, $quarter - 1];
    $next = $quarter === 4 ? [$year + 1, 1] : [$year, $quarter + 1];
    $table = 'mt-2 w-full max-w-2xl rounded-lg border border-zinc-800 bg-zinc-900 text-sm';
@endphp
<x-layouts.app :title="'BTW Q'.$quarter.' '.$year">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">BTW return Q{{ $quarter }} {{ $year }}</h2>
    @include('bookkeeping.print')
    <p class="mt-1 text-sm">
        <span class="print:hidden"><a class="underline" href="{{ route('bookkeeping.return', $previous) }}">Previous quarter</a> ·
        <a class="underline" href="{{ route('bookkeeping.return', $next) }}">Next quarter</a> ·</span>
        due {{ $periods['btw']->due_on->format('j F Y') }}
    </p>
    @if($btw['partial'])
        <p class="mt-3 text-sm text-amber-400">This only covers {{ \Illuminate\Support\Carbon::parse(config('bookkeeping.start_date'))->format('j F Y') }} onwards. Add any earlier sales and costs of this quarter by hand before filing.</p>
    @endif
    <p class="mt-3 text-sm text-zinc-400">Digital and distance sales to EU individuals in {{ $year }}: € {{ $money($distanceSales) }} of € 10.000.</p>
    @if($distanceSales > \App\Services\Bookkeeping\VatReturn::DISTANCE_SALES_THRESHOLD)
        <p class="mt-3 text-sm text-amber-400">Digital and distance sales to EU individuals passed € 10.000 in {{ $year }} (€ {{ $money($distanceSales) }}). From that point they are taxed in the customer’s country (one-stop shop).</p>
    @endif

    <table class="{{ $table }}">
        <thead class="text-left text-zinc-400"><tr><th class="p-2">Box</th><th class="p-2"></th><th class="p-2 text-right">Amount</th><th class="p-2 text-right">BTW</th></tr></thead>
        <tbody>
            @foreach($btw['boxes'] as $box => $row)
                <tr class="border-t border-zinc-800">
                    <td class="p-2"><a class="underline" href="{{ route('bookkeeping.index', ['year' => $year, 'quarter' => $quarter, 'box' => $box]) }}">{{ $box }}</a></td>
                    <td class="p-2">{{ $labels[$box] }}</td>
                    <td class="p-2 text-right">{{ $row['base'] === null ? '' : '€ '.$row['base'] }}</td>
                    <td class="p-2 text-right">{{ $row['tax'] === null ? '' : '€ '.$row['tax'] }}</td>
                </tr>
            @endforeach
            <tr class="border-t border-zinc-800"><td class="p-2">5a</td><td class="p-2">BTW owed</td><td></td><td class="p-2 text-right">€ {{ $btw['due'] }}</td></tr>
            <tr class="border-t border-zinc-800 font-semibold"><td></td><td class="p-2">{{ $btw['total'] < 0 ? 'To get back' : 'To pay' }}</td><td></td><td class="p-2 text-right">€ {{ abs($btw['total']) }}</td></tr>
        </tbody>
    </table>
    <p class="mt-2 max-w-2xl text-sm text-zinc-400 print:hidden">Submit this yourself in <a class="underline" href="https://mijn.belastingdienst.nl/" rel="noreferrer">Mijn Belastingdienst Zakelijk</a>, then mark it as filed. A mistake of € 1.000 of BTW or less in a filed quarter goes in your next return; above that, file a suppletie.</p>
    @include('bookkeeping.filing', ['period' => $periods['btw']])

    @if(isset($periods['icp']))
        <h2 class="mt-8 text-lg font-semibold">ICP list (EU businesses)</h2>
        <table class="{{ $table }}">
            <thead class="text-left text-zinc-400"><tr><th class="p-2">Country</th><th class="p-2">BTW number</th><th class="p-2 text-right">Goods</th><th class="p-2 text-right">Services</th></tr></thead>
            <tbody>
                @foreach($icp as $row)
                    <tr class="border-t border-zinc-800"><td class="p-2">{{ $row['country'] }}</td><td class="p-2">{{ $row['vat_number'] }}</td><td class="p-2 text-right">€ {{ $row['goods'] }}</td><td class="p-2 text-right">€ {{ $row['services'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-2 max-w-2xl text-sm text-zinc-400">The total may differ from box 3b by a few euros of rounding.</p>
        @include('bookkeeping.filing', ['period' => $periods['icp']])
    @endif

    @if(isset($periods['oss']))
        <h2 class="mt-8 text-lg font-semibold">One-stop shop (OSS)</h2>
        <div class="mt-1">@include('bookkeeping.oss-help')</div>
        <table class="{{ $table }}">
            <thead class="text-left text-zinc-400"><tr><th class="p-2">Country</th><th class="p-2">Rate</th><th class="p-2 text-right">Amount</th><th class="p-2 text-right">BTW</th></tr></thead>
            <tbody>
                @foreach($oss as $row)
                    <tr class="border-t border-zinc-800"><td class="p-2">{{ $row['country'] }}</td><td class="p-2">{{ $money($row['rate']) }}%</td><td class="p-2 text-right">€ {{ $money($row['base']) }}</td><td class="p-2 text-right">€ {{ $money($row['tax']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @include('bookkeeping.filing', ['period' => $periods['oss']])
    @endif
</x-layouts.app>
