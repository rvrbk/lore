@php
    $color = $style->colors();
    $fonts = $style->fonts();
    $foreign = $invoice->isForeignCurrency();
    $money = fn (int $cents) => \App\Services\Bookkeeping\Money::format($cents);
    $number = fn (int $cents) => $foreign ? \App\Services\Bookkeeping\Money::formatEnglish($cents) : $money($cents);
    $billed = $invoice->billedAmount(...);
    // "07-12-2026" reads as 12 July to many clients abroad.
    $day = fn (\Carbon\CarbonInterface $date) => $date->format($foreign ? 'j M Y' : 'd-m-Y');
    $sign = $invoice->sign();
    $kind = $invoice->isCreditNote() ? 'Credit note' : 'Invoice';
    $rate = rtrim(rtrim($money($invoice->vatRate()), '0'), ',').'%';
    $sellerName = $seller['trade_name'] ?: $seller['legal_name'];
    $country = fn (?string $code) => strlen((string) $code) === 2 && class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code) : $code;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $kind }} {{ $invoice->number ?? 'draft' }}</title>
    <style>
        @include('partials.pdf-fonts')

        @page { margin: 96px 56px 104px; }
        body { font-family: '{{ $fonts['body'] }}', 'DejaVu Sans', sans-serif; font-size: 10.5px; line-height: 1.4; color: {{ $color['ink'] }}; }
        .band { position: fixed; top: -96px; left: -56px; width: 682px; height: 28px; padding: 16px 56px; background: {{ $color['band'] }}; border-bottom: 3px solid {{ $color['accent'] }}; }
        .band img { height: 28px; vertical-align: middle; }
        .wordmark { margin-left: 8px; font-family: '{{ $fonts['heading'] }}'; font-size: 18px; font-weight: bold; vertical-align: middle; color: {{ $style->onBand() }}; }
        .footer { position: fixed; bottom: -72px; left: 0; width: 100%; padding-top: 6px; border-top: 1px solid #c4ccd4; font-size: 8.5px; text-align: center; }
        .footer a { color: {{ $color['link'] }}; }
        h1 { font-family: '{{ $fonts['heading'] }}', 'DejaVu Sans', sans-serif; font-size: 24px; margin: 0 0 18px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        .parties td { width: 50%; padding-bottom: 18px; }
        .label { font-size: 8.5px; text-transform: uppercase; color: #6b7280; }
        .meta { width: 60%; margin-bottom: 18px; }
        .meta td { padding: 1px 0; }
        .lines th { background: {{ $color['tint'] }}; padding: 5px 6px; }
        .lines td { padding: 5px 6px; border-bottom: 1px solid #c4ccd4; }
        .lines .number, .totals td { text-align: right; white-space: nowrap; }
        .totals { width: 55%; margin: 10px 0 0 45%; page-break-inside: avoid; }
        .totals td { padding: 3px 6px; }
        .total td { border-top: 2px solid {{ $color['accent'] }}; font-weight: bold; font-size: 13px; }
        .after { margin-top: 24px; page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="band">
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path("images/pdf/{$style->value}.png"))) }}" alt="{{ $style->label() }}">
        @if($style->wordmark())<span class="wordmark">{{ $style->wordmark() }}</span>@endif
    </div>
    <div class="footer">
        {{ $sellerName }} · KVK {{ $seller['kvk_number'] }} · BTW-id {{ $seller['btw_id'] }} · IBAN {{ $seller['iban'] }}<br>
        <a href="https://{{ $style->domain() }}">{{ $style->domain() }}</a>
    </div>

    <h1>{{ $invoice->isDraft() ? 'Draft invoice' : $kind }}</h1>

    <table class="parties">
        <tr>
            <td>
                <div class="label">To</div>
                <strong>{{ $buyer['name'] }}</strong><br>
                @if($buyer['street']){{ $buyer['street'] }}<br>@endif
                @if($buyer['postal_code'] || $buyer['city']){{ trim($buyer['postal_code'].' '.$buyer['city']) }}<br>@endif
                @if($buyer['country']){{ $country($buyer['country']) }}<br>@endif
                @if($buyer['vat_number'])VAT number {{ $buyer['vat_number'] }}@endif
            </td>
            <td>
                <div class="label">From</div>
                <strong>{{ $sellerName }}</strong><br>
                @if($seller['legal_name'] && $seller['legal_name'] !== $sellerName){{ $seller['legal_name'] }}<br>@endif
                {{ $seller['street'] }}<br>
                {{ trim($seller['postal_code'].' '.$seller['city']) }}<br>
                @if($seller['country']){{ $country($seller['country']) }}<br>@endif
                KVK {{ $seller['kvk_number'] }}<br>
                BTW-id (VAT number) {{ $seller['btw_id'] }}
                @if($seller['email'])<br>{{ $seller['email'] }}@endif
                @if($seller['phone'])<br>{{ $seller['phone'] }}@endif
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr><td class="label">{{ $kind }} number</td><td>{{ $invoice->number ?? 'Assigned when issued' }}</td></tr>
        <tr><td class="label">{{ $kind }} date</td><td>{{ $day($invoice->date) }}</td></tr>
        <tr><td class="label">Date of supply</td><td>{{ $day($invoice->supplied_on) }}</td></tr>
        @if($invoice->isCreditNote())
            <tr><td class="label">Credits invoice</td><td>{{ $invoice->credits->number }} of {{ $day($invoice->credits->date) }}</td></tr>
        @else
            <tr><td class="label">Due date</td><td>{{ $day($invoice->due_on) }}</td></tr>
        @endif
        @if($invoice->reference)<tr><td class="label">Your reference</td><td>{{ $invoice->reference }}</td></tr>@endif
    </table>

    <table class="lines">
        <thead><tr><th>Description</th><th class="number">Quantity</th><th class="number">Unit price</th><th class="number">VAT</th><th class="number">Amount</th></tr></thead>
        <tbody>
            @foreach($invoice->billedLines() as $line)
                <tr>
                    <td>{{ $line['description'] }}</td>
                    <td class="number">{{ $number($line['quantity']) }}</td>
                    <td class="number">{{ $billed($line['unit_price']) }}</td>
                    <td class="number">{{ $rate }}</td>
                    <td class="number">{{ $billed($sign * \App\Models\Invoice::lineAmount($line)) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Total excluding VAT</td><td>{{ $billed($sign * $invoice->billedNet()) }}</td></tr>
        <tr><td>VAT {{ $rate }}</td><td>{{ $billed($sign * $invoice->billedVat()) }}</td></tr>
        <tr class="total"><td>Total</td><td>{{ $billed($invoice->billedTotal()) }}</td></tr>
    </table>

    <div class="after">
        @if($invoice->vatNote())<p>{{ $invoice->vatNote() }}</p>@endif
        @if($foreign)
            <p>Exchange rate 1 EUR = {{ $invoice->exchangeRateText() }} {{ $invoice->currency }} (European Central Bank, {{ $day($invoice->exchange_rate_date) }}). In euros: total € {{ $money($invoice->total()) }}, of which VAT € {{ $money($sign * $invoice->vat()) }}.</p>
        @endif
        @unless($invoice->isCreditNote())
            <p>
                Please pay {{ $billed($invoice->billedTotal()) }} by {{ $day($invoice->due_on) }} to IBAN {{ $seller['iban'] }}
                @if($seller['bic'])(BIC {{ $seller['bic'] }})@endif
                in the name of {{ $seller['account_holder'] ?: $sellerName }}@if($invoice->number), quoting {{ $invoice->number }}@endif.
            </p>
        @endunless
        @if($invoice->notes)<p>{!! nl2br(e($invoice->notes)) !!}</p>@endif
    </div>
</body>
</html>
