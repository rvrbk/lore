@php($money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents))
<x-layouts.app :title="'Year '.$year">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">Year {{ $year }}</h2>
    <p class="mt-2"><a class="inline-block rounded-md border border-zinc-700 px-3 py-1.5 text-sm" href="{{ route('bookkeeping.year.pdf', $year) }}">Download PDF</a></p>
    <p class="mt-1 text-sm">
        <a class="underline" href="{{ route('bookkeeping.year', $year - 1) }}">{{ $year - 1 }}</a> ·
        <a class="underline" href="{{ route('bookkeeping.year', $year + 1) }}">{{ $year + 1 }}</a>
        · income tax due {{ $period->due_on->format('j F Y') }} (your invitation letter decides)
    </p>
    @if($report['partial'])
        <p class="mt-3 text-sm text-amber-400">This year only covers {{ \Illuminate\Support\Carbon::parse(config('bookkeeping.start_date'))->format('j F Y') }} onwards.</p>
    @endif
    @if(count($report['large_equipment_costs']))
        <div class="mt-3 text-sm text-amber-400">
            <p>Booked as costs, but € 450 or more. Business assets of that size are depreciated over several years:</p>
            <ul class="list-disc pl-5">@foreach($report['large_equipment_costs'] as $entry)<li><a class="underline" href="{{ route('bookkeeping.show', $entry) }}">{{ $entry->description }}</a></li>@endforeach</ul>
        </div>
    @endif

    <div class="mt-4 grid max-w-4xl gap-6 md:grid-cols-2">
        <section>
            <h3 class="font-semibold">Profit and loss</h3>
            @include('bookkeeping.amounts', ['heading' => 'Income', 'rows' => $report['income']])
            @include('bookkeeping.amounts', ['heading' => 'Expenses', 'rows' => $report['expenses']])
            <p class="mt-2 flex justify-between font-semibold"><span>Profit</span><span>€ {{ $money($report['profit']) }}</span></p>
        </section>
        <section>
            <h3 class="font-semibold">Balance sheet, 31 December</h3>
            @include('bookkeeping.amounts', ['heading' => 'Assets', 'rows' => $report['assets']])
            @include('bookkeeping.amounts', ['heading' => 'Liabilities', 'rows' => $report['liabilities']])
            @include('bookkeeping.amounts', ['heading' => 'Equity', 'rows' => $report['equity']])
            <p class="mt-2 flex justify-between text-sm"><span>Result to date</span><span>€ {{ $money($report['result_to_date']) }}</span></p>
        </section>
    </div>
    <p class="mt-4 max-w-2xl text-sm text-zinc-400">These are the business figures. Your income tax return also covers your private situation, deductions such as the investment deduction, and depreciation you have not booked.</p>
    <p class="mt-3 text-sm"><a class="underline" href="{{ route('bookkeeping.export', $year) }}">Download {{ $year }} (CSV and receipts)</a>. Keep a copy somewhere else: records must be kept for 7 years.</p>
    @include('bookkeeping.filing', ['period' => $period])
</x-layouts.app>
