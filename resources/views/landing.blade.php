@php
    $title = 'Lore: the control center for your business, built around how you work';
    $description = 'Lore is a control center for your business: pages, a board, reminders, files and the modules you need, run by you and your AI assistant through MCP. We work out what fits your business together and build around that.';
    $image = url('lore-share.png');
    $book = route('pointy.show', 'lore');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="{{ asset('theme.js') }}"></script>
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Lore">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Lore: the control center for your business. Built around how you work, together with you.">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $image }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Press+Start+2P&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'Organization', '@id' => url('/').'#organization', 'name' => 'Lore', 'url' => url('/'), 'logo' => url('icon-512.png')],
            ['@type' => 'WebSite', '@id' => url('/').'#website', 'url' => url('/'), 'name' => 'Lore', 'publisher' => ['@id' => url('/').'#organization'], 'inLanguage' => 'en'],
            ['@type' => 'SoftwareApplication', 'name' => 'Lore', 'url' => url('/'), 'description' => $description, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'image' => $image, 'publisher' => ['@id' => url('/').'#organization']],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @if (app()->isProduction() && config('services.google_analytics.measurement_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.google_analytics.measurement_id') }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', @json(config('services.google_analytics.measurement_id')));
        </script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-zinc-950 text-zinc-200 antialiased">
@php($button = 'inline-block border border-indigo-500 bg-indigo-600 px-5 py-3 text-sm font-medium text-white hover:bg-indigo-700')
<header class="mx-auto flex max-w-5xl items-center justify-between gap-3 p-4 sm:gap-4 sm:p-6">
    <a href="{{ url('/') }}" class="flex items-center gap-2.5 font-pixel text-base text-zinc-100">
        <img src="{{ asset('favicon.svg') }}" alt="" class="size-7" style="image-rendering: pixelated">Lore<span class="text-indigo-400">_</span>
    </a>
    <span class="mr-auto hidden text-xs text-zinc-500 sm:inline">a <a href="https://verbeek.ug" target="_blank" rel="noopener" class="text-zinc-300 hover:text-zinc-100">verbeek<span class="text-orange-500">.</span>ug</a> platform</span>
    <nav class="flex items-center gap-3 whitespace-nowrap text-sm sm:gap-5">
        <a href="{{ route('login') }}" class="text-zinc-400 hover:text-zinc-200">Log in</a>
        <a href="{{ $book }}" class="border border-zinc-700 px-3 py-1.5 hover:bg-zinc-900">Book<span class="hidden sm:inline"> a conversation</span></a>
    </nav>
</header>

<main class="mx-auto max-w-5xl space-y-24 px-6 pb-24 pt-10">
    <section>
        <h1 class="max-w-3xl text-2xl leading-relaxed text-zinc-100 sm:text-3xl">The control center for your business.</h1>
        <p class="mt-6 max-w-2xl text-lg text-zinc-300">Built around how you work, together with you. Your notes, tasks, reminders and files in one place, plus the modules your business actually needs. Your AI assistant works in it too.</p>
        <div class="mt-8 flex flex-wrap items-center gap-4">
            <a href="{{ $book }}" class="{{ $button }}">Book a conversation</a>
            <span class="text-sm text-zinc-500">Lore is by invitation. We start with a talk.</span>
        </div>
    </section>

    <section aria-labelledby="how">
        <h2 id="how" class="text-lg text-zinc-100">How it works</h2>
        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="border border-zinc-800 bg-zinc-900 p-5"><div class="font-pixel text-xs text-indigo-400">1</div><h3 class="mt-3 text-sm text-zinc-100">Talk it through</h3><p class="mt-2 text-sm text-zinc-400">We look at how your business runs today: what you keep track of, what slips, what you repeat every week.</p></div>
            <div class="border border-zinc-800 bg-zinc-900 p-5"><div class="font-pixel text-xs text-indigo-400">2</div><h3 class="mt-3 text-sm text-zinc-100">We build it</h3><p class="mt-2 text-sm text-zinc-400">We switch on what fits and build what is missing, around your way of working. No fixed package to bend yourself around.</p></div>
            <div class="border border-zinc-800 bg-zinc-900 p-5"><div class="font-pixel text-xs text-indigo-400">3</div><h3 class="mt-3 text-sm text-zinc-100">Run it via MCP</h3><p class="mt-2 text-sm text-zinc-400">Use it in the browser, or let your AI assistant do the work through Lore's MCP tools.</p></div>
        </div>
    </section>

    <section aria-labelledby="core">
        <h2 id="core" class="text-lg text-zinc-100">The core, in every workspace</h2>
        <p class="mt-3 max-w-2xl text-sm text-zinc-400">Everything below is there from day one.</p>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach([
                ['Pages', 'A wiki for how your business works. Link pages with [[Title]], keep every revision, make a space private when it should be.'],
                ['Board', 'A Kanban board with todo, in progress and done, including recurring tasks.'],
                ['Reminders', 'Due times, repeats, and links to the page or task they belong to. A morning digest can reach you on Telegram.'],
                ['Files', 'One library for your finished files, with categories and tags, and links you can share.'],
                ['Search', 'One search across everything your workspace holds.'],
                ['Workspaces', 'A workspace is your team: members share pages, cards and files.'],
            ] as [$name, $text])
                <div class="border border-zinc-800 bg-zinc-900 p-5"><h3 class="text-sm text-zinc-100">{{ $name }}</h3><p class="mt-2 text-sm text-zinc-400">{{ $text }}</p></div>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="modules">
        <h2 id="modules" class="text-lg text-zinc-100">Modules, chosen with you</h2>
        <p class="mt-3 max-w-2xl text-sm text-zinc-400">Each workspace has only the modules it needs, and so does its assistant. Today that can be:</p>
        <ul class="mt-6 grid gap-3 text-sm sm:grid-cols-2">
            <li class="border border-zinc-800 bg-zinc-900 p-4"><strong class="text-zinc-100">Clients</strong><br><span class="text-zinc-400">Who you work for, owned by a person and shared with the workspace.</span></li>
            <li class="border border-zinc-800 bg-zinc-900 p-4"><strong class="text-zinc-100">Hours</strong><br><span class="text-zinc-400">Everyone logs their own time. The workspace sees the total of its members.</span></li>
            <li class="border border-zinc-800 bg-zinc-900 p-4"><strong class="text-zinc-100">Company</strong><br><span class="text-zinc-400">Your business details, kept in one place.</span></li>
            <li class="border border-zinc-800 bg-zinc-900 p-4"><strong class="text-zinc-100">Scheduling</strong><br><span class="text-zinc-400">Booking pages where people pick a time that is free.</span></li>
        </ul>
        <p class="mt-4 max-w-2xl text-sm text-zinc-400">Missing something? That is what the conversation is for. What works for your business gets built, and what does not is left out.</p>
    </section>

    <section aria-labelledby="mcp">
        <h2 id="mcp" class="text-lg text-zinc-100">Your assistant works inside it</h2>
        <p class="mt-3 max-w-2xl text-sm text-zinc-400">Lore runs an MCP server, so an AI assistant can read and write your workspace with real tools instead of copy and paste. It only gets the tools of the modules your workspace has.</p>
        <div class="mt-6 max-w-2xl border border-zinc-800 bg-zinc-900 p-5 text-sm">
            <p class="text-zinc-500">You</p>
            <p class="mt-1 text-zinc-200">Put the Acme proposal on the board, due Friday, and remind me Thursday morning.</p>
            <p class="mt-4 text-zinc-500">Assistant, using Lore</p>
            <p class="mt-1 text-zinc-300">Added the card "Acme proposal" to todo and set a reminder for Thursday at 09:00.</p>
        </div>
    </section>

    <section aria-labelledby="start" class="border border-zinc-800 bg-zinc-900 p-8">
        <h2 id="start" class="text-lg text-zinc-100">Start with a conversation</h2>
        <p class="mt-3 max-w-2xl text-sm text-zinc-400">Thirty minutes, on a video call. Tell us how your business runs, and we will say honestly whether Lore fits.</p>
        <a href="{{ $book }}" class="{{ $button }} mt-6">Book a conversation</a>
    </section>
</main>

<footer class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 border-t border-zinc-800 px-6 py-8 text-sm text-zinc-500">
    <span>Lore, a <a href="https://verbeek.ug" target="_blank" rel="noopener" class="text-zinc-300 hover:text-zinc-100">verbeek<span class="text-orange-500">.</span>ug</a> platform</span>
    <span class="flex gap-5"><a href="{{ route('privacy') }}" class="hover:text-zinc-300">Privacy</a><a href="{{ route('login') }}" class="hover:text-zinc-300">Log in</a></span>
</footer>
</body>
</html>
