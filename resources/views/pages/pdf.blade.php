<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $page->title }}</title>
    <style>
        @foreach(['Regular' => ['normal', 'normal'], 'Bold' => ['bold', 'normal'], 'Italic' => ['normal', 'italic'], 'BoldItalic' => ['bold', 'italic']] as $file => [$weight, $style])
        @font-face { font-family: 'Ubuntu'; font-weight: {{ $weight }}; font-style: {{ $style }}; src: url('{{ resource_path("fonts/ubuntu/Ubuntu-{$file}.ttf") }}') format('truetype'); }
        @endforeach

        /* The look of verbeek.ug: Ubuntu, slate and orange. DejaVu fills in the checkbox signs Ubuntu lacks. */
        @page { margin: 96px 56px 64px; }
        body { font-family: 'Ubuntu', 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.4; color: #212e3c; }
        .band { position: fixed; top: -96px; left: -56px; width: 682px; height: 40px; padding: 10px 56px; background: #18222d; border-bottom: 3px solid #ff7a1a; }
        .band img { height: 40px; }
        .address { position: fixed; bottom: -36px; left: 0; width: 100%; padding-top: 6px; border-top: 1px solid #a9b7c6; font-size: 9px; text-align: right; }
        h1, h2, h3, h4 { color: #18222d; line-height: 1.2; letter-spacing: -0.3px; page-break-after: avoid; }
        h1 { font-size: 24px; margin: 0 0 16px; }
        h2 { font-size: 16px; margin: 20px 0 8px; }
        h3 { font-size: 13px; }
        a { color: #c65400; }
        img { max-width: 100%; }
        li.task { list-style-type: none; }
        code, pre { font-family: 'DejaVu Sans Mono', monospace; font-size: 9.5px; }
        pre { background: #e8edf2; padding: 8px; white-space: pre-wrap; word-wrap: break-word; }
        blockquote { margin-left: 0; padding-left: 10px; border-left: 3px solid #ff7a1a; color: #2e3d4f; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #a9b7c6; padding: 4px 6px; text-align: left; }
        th { background: #18222d; color: #fff; }
    </style>
</head>
<body>
    <div class="band"><img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path('images/verbeek-ug-logo.png'))) }}" alt="verbeek.ug"></div>
    <div class="address"><a href="https://verbeek.ug">verbeek.ug</a></div>
    <h1>{{ $page->title }}</h1>
    {!! $page->printableHtml() !!}
</body>
</html>
