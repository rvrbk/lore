<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        /* DejaVu Sans ships with dompdf and has the euro sign. */
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #000; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 18px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
        .number { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; }
        .note { color: #444; margin: 2px 0; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="note">{{ $subject ?? 'Bookkeeping' }} overview from Lore, made {{ today()->format('j F Y') }}. This is not a Belastingdienst form.</p>
    @yield('content')
</body>
</html>
