@php
    $color = $style->colors();
    $fonts = $style->fonts();
    $files = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono'];
    $variants = ['Regular' => ['normal', 'normal'], 'Bold' => ['bold', 'normal'], 'Italic' => ['normal', 'italic'], 'BoldItalic' => ['bold', 'italic']];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $page->title }}</title>
    <style>
        @foreach(array_unique($fonts) as $family)
            @foreach($variants as $variant => [$weight, $slant])
                @if(is_file($file = resource_path("fonts/{$family}/{$files[$family]}-{$variant}.ttf")))
        @font-face { font-family: '{{ $family }}'; font-weight: {{ $weight }}; font-style: {{ $slant }}; src: url('{!! $file !!}') format('truetype'); }
                @endif
            @endforeach
        @endforeach

        /* DejaVu fills in the signs the brand fonts lack, such as the checkboxes. */
        @page { margin: 96px 56px 64px; }
        body { font-family: '{{ $fonts['body'] }}', 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.4; color: {{ $color['ink'] }}; }
        .band { position: fixed; top: -96px; left: -56px; width: 682px; height: 28px; padding: 16px 56px; background: {{ $color['band'] }}; border-bottom: 3px solid {{ $color['accent'] }}; }
        .band img { height: 28px; vertical-align: middle; }
        .wordmark { margin-left: 8px; font-family: '{{ $fonts['heading'] }}'; font-size: 18px; font-weight: bold; vertical-align: middle; }
        .address { position: fixed; bottom: -36px; left: 0; width: 100%; padding-top: 6px; border-top: 1px solid #c4ccd4; font-size: 9px; text-align: right; }
        h1, h2, h3, h4 { font-family: '{{ $fonts['heading'] }}', 'DejaVu Sans', sans-serif; line-height: 1.2; page-break-after: avoid; }
        h1 { font-size: 24px; margin: 0 0 16px; }
        h2 { font-size: 16px; margin: 20px 0 8px; }
        h3 { font-size: 13px; }
        a { color: {{ $color['link'] }}; }
        img { max-width: 100%; }
        li.task { list-style-type: none; }
        code, pre { font-family: 'DejaVu Sans Mono', monospace; font-size: 9.5px; }
        pre { background: {{ $color['tint'] }}; padding: 8px; white-space: pre-wrap; word-wrap: break-word; }
        blockquote { margin-left: 0; padding-left: 10px; border-left: 3px solid {{ $color['accent'] }}; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #c4ccd4; padding: 4px 6px; text-align: left; }
        th { background: {{ $color['tint'] }}; }
    </style>
</head>
<body>
    <div class="band">
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path("images/pdf/{$style->value}.png"))) }}" alt="{{ $style->label() }}">
        @if($style->wordmark())<span class="wordmark">{{ $style->wordmark() }}</span>@endif
    </div>
    <div class="address"><a href="https://{{ $style->domain() }}">{{ $style->domain() }}</a></div>
    <h1>{{ $page->title }}</h1>
    {!! $page->printableHtml() !!}
</body>
</html>
