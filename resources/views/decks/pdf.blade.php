@php
    // The web slides (resources/css/deck.css) at two thirds of their size, laid out with what dompdf supports: tables, not flex.
    $color = $style->colors();
    $fonts = $style->fonts();
    $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path("images/pdf/{$style->value}.png")));
    $perRow = ['cards' => 4, 'steps' => 4, 'columns' => 2, 'gallery' => 3];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $deck->title }}</title>
    <style>
        @include('partials.pdf-fonts')

        @page { margin: 0; }
        body { margin: 0; font-family: '{{ $fonts['body'] }}', 'DejaVu Sans', sans-serif; font-size: 27px; line-height: 1.3; color: {{ $color['ink'] }}; }
        .slide { position: relative; width: 1280px; height: 720px; overflow: hidden; page-break-after: always; }
        .slide.last { page-break-after: auto; }
        .content { position: absolute; top: 74px; left: 85px; width: 1110px; height: 550px; overflow: hidden; }
        h1, h2, h3, h4 { margin: 0 0 16px; font-family: '{{ $fonts['heading'] }}', 'DejaVu Sans', sans-serif; line-height: 1.1; }
        h1 { font-size: 64px; }
        h2 { font-size: 53px; }
        h3 { font-size: 31px; }
        .edge { position: absolute; left: 0; top: 0; width: 16px; height: 720px; background: {{ $color['accent'] }}; }
        .rule { width: 107px; height: 7px; margin: 0 0 16px; background: {{ $color['accent'] }}; }
        p, ul, ol, table, pre, blockquote { margin: 0 0 16px; }
        ul, ol { padding-left: 28px; }
        a { color: {{ $color['link'] }}; }
        img { max-width: 1100px; max-height: 400px; }
        .content table { width: 100%; border-collapse: collapse; }
        .content th, .content td { padding: 8px 13px; border: 1px solid #c4ccd4; text-align: left; }
        .content th { background: {{ $color['tint'] }}; }
        pre { padding: 18px; background: {{ $color['tint'] }}; font-family: 'DejaVu Sans Mono', monospace; font-size: 21px; white-space: pre-wrap; }
        blockquote { margin-left: 0; padding-left: 21px; border-left: 5px solid {{ $color['accent'] }}; }

        .content table.sections { margin: 24px 0 0; border-collapse: separate; border-spacing: 0; }
        .content table.sections td { padding: 0; border: 0; vertical-align: top; background: none; }
        .content table.sections td.gap { width: 27px; }
        .layout-cards table.sections td.section, .layout-steps table.sections td.section { padding: 24px; background: {{ $color['tint'] }}; border-top: 7px solid {{ $color['accent'] }}; height: 245px; font-size: 23px; }
        .layout-columns table.sections td.section { padding-top: 21px; border-top: 7px solid {{ $color['accent'] }}; }
        .layout-gallery table.sections td.section { font-size: 23px; }
        .layout-cards img, .layout-steps img { max-width: 200px; max-height: 200px; }
        .layout-columns img { max-width: 540px; max-height: 300px; }
        .layout-gallery img { max-width: 350px; max-height: 260px; }
        .number { margin-bottom: 10px; color: {{ $color['link'] }}; font-family: '{{ $fonts['heading'] }}'; font-size: 56px; font-weight: bold; line-height: 1; }

        .brand { position: absolute; left: 85px; bottom: 32px; padding: 6px 12px; background: {{ $color['band'] }}; color: {{ $style->onBand() }}; font-family: '{{ $fonts['heading'] }}'; font-size: 16px; font-weight: bold; }
        .brand img { height: 24px; vertical-align: middle; }
        .brand span { margin-left: 8px; vertical-align: middle; }

        .layout-cover { background: {{ $color['band'] }}; color: {{ $style->onBand() }}; }
        .layout-cover .content { top: 220px; height: 390px; font-size: 35px; }
        .layout-cover h1 { font-size: 80px; width: 1050px; }
        .layout-cover .content a { color: {{ $style->onBand() }}; }
        .layout-cover .brand { top: 74px; bottom: auto; padding: 0; font-size: 37px; }
        .layout-cover .brand img { height: 64px; }
        .stripe { position: absolute; left: 0; bottom: 0; width: 1280px; height: 16px; background: {{ $color['accent'] }}; }
        .address { position: absolute; left: 85px; bottom: 42px; color: {{ $style->onBand() }}; font-size: 20px; text-decoration: none; }

        .layout-statement { background: {{ $color['accent'] }}; color: {{ $style->onAccent() }}; }
        .layout-statement .content { font-size: 32px; }
        .layout-statement h2 { font-size: 32px; }
        .layout-statement .content a { color: {{ $style->onAccent() }}; }
        .layout-statement .lead { font-family: '{{ $fonts['heading'] }}', 'DejaVu Sans', sans-serif; font-size: 60px; font-weight: bold; line-height: 1.15; }

        /* Centres the content in its box, as the web slides do. */
        .content table.middle { width: 1110px; height: 550px; margin: 0; border-collapse: collapse; }
        .content table.middle > tr > td, .content table.middle > tbody > tr > td { height: 550px; padding: 0; border: 0; vertical-align: middle; background: none; }
        .content table.middle td.bottom { vertical-align: bottom; }
        .layout-cover .content table.middle, .layout-cover .content table.middle > tr > td, .layout-cover .content table.middle > tbody > tr > td { height: 390px; }
    </style>
</head>
<body>
    @forelse($slides as $slide)
        @php
            $layout = $slide['layout'];
            $intro = \App\Models\Page::inlineUploads($slide['intro']);
            if ($layout === 'statement') {
                $intro = preg_replace('/<p>/', '<p class="lead">', $intro, 1);
            }
            if (! in_array($layout, ['cover', 'statement'], true)) {
                $intro = preg_replace('/<\/h2>/', '</h2><div class="rule"></div>', $intro, 1);
            }
            $columns = $perRow[$layout] ?? 1;
            // Dompdf shares a table's width badly, so each box gets its own, less its padding.
            $inRow = max(1, min($columns, count($slide['sections'])));
            $width = intdiv(1110 - 27 * ($inRow - 1), $inRow) - (in_array($layout, ['cards', 'steps'], true) ? 48 : 0);
            $columns = min($columns, max(1, count($slide['sections'])));
        @endphp
        <div class="slide layout-{{ $layout }} @if($loop->last) last @endif">
            @if(! in_array($layout, ['cover', 'statement'], true))<div class="edge"></div>@endif
            <div class="content">
                <table class="middle"><tr><td @if($layout === 'cover') class="bottom" @endif>
                    {!! $intro !!}
                    @foreach(array_chunk($slide['sections'], $columns, true) as $row)
                        <table class="sections" style="width: {{ count($row) === $inRow ? 1110 : count($row) * (intdiv(1110 - 27 * ($inRow - 1), $inRow) + 27) - 27 }}px"><tr>
                            @foreach($row as $number => $section)
                                @if(! $loop->first)<td class="gap" style="width: 27px"></td>@endif
                                <td class="section" style="width: {{ $width }}px">
                                    @if($layout === 'steps')<div class="number">{{ $number + 1 }}</div>@endif
                                    {!! \App\Models\Page::inlineUploads($section) !!}
                                </td>
                            @endforeach
                        </tr></table>
                    @endforeach
                </td></tr></table>
            </div>
            <div class="brand">
                <img src="{{ $logo }}" alt="{{ $style->label() }}">
                @if($style->wordmark())<span>{{ $style->wordmark() }}</span>@endif
            </div>
            @if($layout === 'cover')
                <a class="address" href="https://{{ $style->domain() }}">{{ $style->domain() }}</a>
                <div class="stripe"></div>
            @endif
        </div>
    @empty
        <div class="slide last"><div class="content"><p>This deck has no slides yet.</p></div></div>
    @endforelse
</body>
</html>
