@extends('bookkeeping.pdf.layout', ['title' => 'Hours '.$year, 'subject' => 'Hours'])

@section('content')
    @php($time = fn (int $minutes) => \App\Services\Hours\Duration::format($minutes))
    <p class="note">{{ $name }}. Total {{ $time($summary['minutes']) }}: client work {{ $time($summary['client_minutes']) }}, other work {{ $time($summary['other_minutes']) }}. Urencriterium: {{ intdiv($summary['target_minutes'], 60) }} hours.</p>
    <table>
        <tr><th>Date</th><th>Client</th><th>Description</th><th class="number">Hours</th></tr>
        @forelse($entries as $entry)
            <tr><td>{{ $entry->date->format('d-m-Y') }}</td><td>{{ $entry->client?->name }}</td><td>{{ $entry->description }}</td><td class="number">{{ $time($entry->minutes) }}</td></tr>
        @empty
            <tr><td colspan="4">Nothing.</td></tr>
        @endforelse
        <tr class="total"><td colspan="3">Total</td><td class="number">{{ $time($summary['minutes']) }}</td></tr>
    </table>
@endsection
