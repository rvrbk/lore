@php
    $color = $style->colors();
    $fonts = $style->fonts();
    $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path("images/pdf/{$style->value}.png")));
    $total = count($post->slides);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $post->subject }}</title>
    <style>
        @include('partials.pdf-fonts')

        @page { margin: 0; }
        body { margin: 0; font-family: '{{ $fonts['body'] }}', 'DejaVu Sans', sans-serif; color: {{ $color['ink'] }}; }
        /* Dompdf lays out at 96 dpi, so a 540 point page is 720 pixels square. */
        .slide { position: relative; width: 720px; height: 719px; overflow: hidden; background: #ffffff; page-break-after: always; }
        .slide:last-child { page-break-after: auto; }
        .dark { background: {{ $color['accent'] }}; color: {{ $style->onAccent() }}; }
        .head { position: absolute; top: 40px; left: 56px; }
        .head img { height: 36px; vertical-align: middle; }
        .wordmark { margin-left: 10px; font-family: '{{ $fonts['heading'] }}'; font-size: 22px; font-weight: bold; vertical-align: middle; }
        .foot { position: absolute; left: 56px; bottom: 32px; width: 608px; padding-top: 12px; border-top: 3px solid {{ $color['accent'] }}; font-size: 16px; }
        .count { position: absolute; right: 0; top: 12px; }
        .body { position: absolute; top: 120px; left: 56px; width: 608px; }
        .kicker { margin-bottom: 14px; font-size: 18px; font-weight: bold; text-transform: uppercase; letter-spacing: 2px; color: {{ $color['link'] }}; }
        h1 { margin: 0 0 18px; font-family: '{{ $fonts['heading'] }}', 'DejaVu Sans', sans-serif; font-size: 36px; line-height: 0.95; }
        .cover h1 { font-size: 54px; }
        .text { margin: 0 0 8px; font-size: 22px; line-height: 1.05; }
        .value { font-family: '{{ $fonts['heading'] }}'; font-size: 130px; font-weight: bold; line-height: 0.9; color: {{ $color['link'] }}; }
        table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
        td { vertical-align: middle; font-size: 20px; line-height: 0.95; }
        .row td { height: 36px; background: {{ $color['tint'] }}; padding: 8px 16px; }
        .row td.mark { width: 22px; text-align: center; background: {{ $color['accent'] }}; color: {{ $style->onAccent() }}; font-weight: bold; }
        .columns { border-spacing: 0; table-layout: fixed; }
        .columns td.column { width: 50%; vertical-align: top; padding: 18px; font-size: 20px; }
        .columns td.left { background: #f1f1f1; }
        .columns td.right { background: {{ $color['tint'] }}; border-top: 5px solid {{ $color['accent'] }}; }
        .column h2 { margin: 0 0 14px; font-family: '{{ $fonts['heading'] }}'; font-size: 22px; }
        .column p { margin: 0 0 14px; }
        /* On the accent colour the kicker and rule take its text colour. */
        .dark .kicker { color: {{ $style->onAccent() }}; }
        .dark .foot { border-top-color: {{ $style->onAccent() }}; }
        /* A logo drawn for a dark band keeps it everywhere; the others need white behind them on the accent colour. */
        .head, .dark .head { padding: 8px 12px; margin-left: -12px; top: 32px; background: {{ $color['band'] }}; color: {{ $style->onBand() }}; }
    </style>
</head>
<body>
@foreach($post->slides as $number => $slide)
    <div class="slide {{ $slide['layout'] }} {{ in_array($slide['layout'], ['cover', 'closing'], true) ? 'dark' : '' }}">
        <div class="head">
            <img src="{{ $logo }}" alt="{{ $style->label() }}">
            @if($style->wordmark())<span class="wordmark">{{ $style->wordmark() }}</span>@endif
        </div>
        <div class="body">
            @if(! empty($slide['kicker']))<div class="kicker">{{ $slide['kicker'] }}</div>@endif
            @if($slide['layout'] === 'stat')<div class="value">{{ $slide['value'] ?? '' }}</div>@endif
            <h1>{{ $slide['title'] }}</h1>
            @if(! empty($slide['text']))<p class="text">{{ $slide['text'] }}</p>@endif
            @if(in_array($slide['layout'], ['list', 'steps'], true))
                <table>
                    @foreach($slide['items'] ?? [] as $index => $item)
                        <tr class="row"><td class="mark">{{ $slide['layout'] === 'steps' ? $index + 1 : '›' }}</td><td>{{ $item }}</td></tr>
                    @endforeach
                </table>
            @endif
            @if($slide['layout'] === 'compare')
                <table class="columns">
                    <tr>
                        @foreach(['left', 'right'] as $side)
                            <td class="column {{ $side }}">
                                <h2>{{ $slide[$side]['heading'] ?? '' }}</h2>
                                @foreach($slide[$side]['items'] ?? [] as $item)<p>{{ $item }}</p>@endforeach
                            </td>
                        @endforeach
                    </tr>
                </table>
            @endif
        </div>
        <div class="foot">{{ $style->domain() }}@if($total > 1)<span class="count">{{ $number + 1 }} / {{ $total }}</span>@endif</div>
    </div>
@endforeach
</body>
</html>
