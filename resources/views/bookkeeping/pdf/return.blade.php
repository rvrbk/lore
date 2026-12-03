@extends('bookkeeping.pdf.layout', ['title' => 'BTW return Q'.$quarter.' '.$year])

@section('content')
    @php($money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents))
    <p class="note">Due {{ $periods['btw']->due_on->format('j F Y') }}.
        @if($periods['btw']->filed_at) Filed on {{ $periods['btw']->filed_at->format('j F Y') }}; these are the figures as filed. @else Not marked as filed. @endif
    </p>
    @if($btw['partial'])
        <p class="note">This only covers {{ \Illuminate\Support\Carbon::parse(config('bookkeeping.start_date'))->format('j F Y') }} onwards.</p>
    @endif

    <h2>BTW return</h2>
    <table>
        <tr><th>Box</th><th></th><th class="number">Amount</th><th class="number">BTW</th></tr>
        @foreach($btw['boxes'] as $box => $row)
            <tr>
                <td>{{ $box }}</td>
                <td>{{ \App\Services\Bookkeeping\VatReturn::BOXES[$box]['label'] }}</td>
                <td class="number">{{ $row['base'] === null ? '' : '€ '.$row['base'] }}</td>
                <td class="number">{{ $row['tax'] === null ? '' : '€ '.$row['tax'] }}</td>
            </tr>
        @endforeach
        <tr><td>5a</td><td>BTW owed</td><td></td><td class="number">€ {{ $btw['due'] }}</td></tr>
        <tr class="total"><td></td><td>{{ $btw['total'] < 0 ? 'To get back' : 'To pay' }}</td><td></td><td class="number">€ {{ abs($btw['total']) }}</td></tr>
    </table>

    @if(isset($periods['icp']))
        <h2>ICP list (EU businesses)</h2>
        <table>
            <tr><th>Country</th><th>BTW number</th><th class="number">Goods</th><th class="number">Services</th></tr>
            @foreach($icp as $row)
                <tr><td>{{ $row['country'] }}</td><td>{{ $row['vat_number'] }}</td><td class="number">€ {{ $row['goods'] }}</td><td class="number">€ {{ $row['services'] }}</td></tr>
            @endforeach
        </table>
        <p class="note">The total may differ from box 3b by a few euros of rounding.</p>
    @endif

    @if(isset($periods['oss']))
        <h2>One-stop shop (OSS)</h2>
        <table>
            <tr><th>Country</th><th>Rate</th><th class="number">Amount</th><th class="number">BTW</th></tr>
            @foreach($oss as $row)
                <tr><td>{{ $row['country'] }}</td><td>{{ $money($row['rate']) }}%</td><td class="number">€ {{ $money($row['base']) }}</td><td class="number">€ {{ $money($row['tax']) }}</td></tr>
            @endforeach
        </table>
    @endif
@endsection
