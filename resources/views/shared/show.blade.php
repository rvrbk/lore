<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $upload->title])
    <meta name="robots" content="noindex, nofollow">
</head>
<body class="min-h-screen bg-zinc-950 text-zinc-200 antialiased">
<main class="mx-auto max-w-2xl p-4 sm:p-8">
    <h1 class="font-pixel text-base text-zinc-100">{{ $upload->title }}</h1>
    @if($upload->description)<p class="mt-3 whitespace-pre-line text-sm text-zinc-300">{{ $upload->description }}</p>@endif
    @if($upload->isConvertibleImage())
        <img src="{{ route('shared.download', ['token' => $upload->share_token, 'format' => 'webp', 'width' => 1280, 'inline' => 1]) }}" alt="{{ $upload->title }}" class="mt-4 max-h-96 border border-zinc-800 bg-zinc-900 object-contain">
        <form method="GET" action="{{ route('shared.download', $upload->share_token) }}" class="mt-4 grid gap-3 border border-zinc-800 bg-zinc-900 p-4 text-sm sm:grid-cols-2">
            @include('library._format-fields')
            <div class="sm:col-span-2"><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Download</button></div>
        </form>
    @else
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border border-zinc-800 bg-zinc-900 p-4 text-sm">
            <span class="break-all text-zinc-400">{{ $upload->original_name }} · {{ $upload->humanSize() }}</span>
            <a href="{{ route('shared.download', $upload->share_token) }}" class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Download</a>
        </div>
    @endif
</main>
</body>
</html>
