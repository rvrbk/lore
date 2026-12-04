<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $page->title }}</title>
    <style>
        /* DejaVu ships with dompdf and has the checkbox and euro signs. */
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; line-height: 1.4; color: #000; }
        h1 { font-size: 20px; }
        h2 { font-size: 15px; }
        h3 { font-size: 12px; }
        h1, h2, h3, h4 { page-break-after: avoid; }
        a { color: #1d4ed8; }
        img { max-width: 100%; }
        code, pre { font-family: 'DejaVu Sans Mono', monospace; font-size: 9.5px; }
        pre { background: #f2f2f2; padding: 8px; white-space: pre-wrap; word-wrap: break-word; }
        blockquote { margin-left: 0; padding-left: 10px; border-left: 3px solid #999; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
    </style>
</head>
<body>
    <h1>{{ $page->title }}</h1>
    {!! $page->printableHtml() !!}
</body>
</html>
