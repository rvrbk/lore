@extends('bookkeeping.pdf.layout', ['title' => 'Year report '.$year])

@section('content')
    @php($money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents))
    <p class="note">
        @if($period->filed_at) Income tax filed on {{ $period->filed_at->format('j F Y') }}; these are the figures as filed. @else Income tax not marked as filed. @endif
    </p>
    @if($report['partial'])
        <p class="note">This year only covers {{ \Illuminate\Support\Carbon::parse(config('bookkeeping.start_date'))->format('j F Y') }} onwards.</p>
    @endif

    <h2>Profit and loss</h2>
    <table>
        @foreach(['Income' => 'income', 'Expenses' => 'expenses'] as $heading => $key)
            <tr><th colspan="2">{{ $heading }}</th></tr>
            @forelse($report[$key] as $row)
                <tr><td>{{ $row['code'] }} {{ $row['name'] }}</td><td class="number">€ {{ $money($row['amount']) }}</td></tr>
            @empty
                <tr><td colspan="2">Nothing.</td></tr>
            @endforelse
        @endforeach
        <tr class="total"><td>Profit</td><td class="number">€ {{ $money($report['profit']) }}</td></tr>
    </table>

    <h2>Balance sheet, 31 December</h2>
    <table>
        @foreach(['Assets' => 'assets', 'Liabilities' => 'liabilities', 'Equity' => 'equity'] as $heading => $key)
            <tr><th colspan="2">{{ $heading }}</th></tr>
            @forelse($report[$key] as $row)
                <tr><td>{{ $row['code'] }} {{ $row['name'] }}</td><td class="number">€ {{ $money($row['amount']) }}</td></tr>
            @empty
                <tr><td colspan="2">Nothing.</td></tr>
            @endforelse
        @endforeach
        <tr><td>Result to date</td><td class="number">€ {{ $money($report['result_to_date']) }}</td></tr>
    </table>

    @if(count($report['large_equipment_costs']))
        <h2>Booked as costs, but € 450 or more</h2>
        <p class="note">Business assets of that size are depreciated over several years.</p>
        <ul>@foreach($report['large_equipment_costs'] as $entry)<li>{{ $entry->date->format('d-m-Y') }} {{ $entry->description }}</li>@endforeach</ul>
    @endif
    <p class="note">Business figures only: your income tax return also covers your private situation, deductions and depreciation you have not booked.</p>
@endsection
