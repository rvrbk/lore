@php
    $color = $style->colors();
    $fonts = $style->fonts();
    $darkBand = $color['band'] !== '#ffffff';
    $darkOnAccent = in_array($style, [\App\Support\PdfStyle::VerbeekUg, \App\Support\PdfStyle::PromptATool], true);
    $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path("images/pdf/{$style->value}.png")));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->title }}</title>
    @vite(['resources/css/deck.css', 'resources/js/deck.js'])
</head>
<body style="--band: {{ $color['band'] }}; --on-band: {{ $darkBand ? '#ffffff' : $color['ink'] }}; --ink: {{ $color['ink'] }}; --accent: {{ $color['accent'] }}; --on-accent: {{ $darkOnAccent ? $color['ink'] : '#ffffff' }}; --link: {{ $color['link'] }}; --tint: {{ $color['tint'] }}; --heading: '{{ $fonts['heading'] }}'; --body: '{{ $fonts['body'] }}';">
    <nav class="controls">
        <a href="{{ route('pages.show', $page) }}" data-deck-exit>Back to page</a>
        <button type="button" data-deck-print>Save as PDF</button>
    </nav>
    <main class="deck">
        @forelse($slides as $slide)
            <section class="slide layout-{{ $slide['layout'] }}">
                <div class="brand">
                    <img src="{{ $logo }}" alt="{{ $style->label() }}">
                    @if($style->wordmark())<span>{{ $style->wordmark() }}</span>@endif
                </div>
                <div class="content">
                    <div class="intro">{!! $slide['intro'] !!}</div>
                    @if($slide['sections'])
                        <div class="sections">
                            @foreach($slide['sections'] as $section)
                                <div class="section">{!! $section !!}</div>
                            @endforeach
                        </div>
                    @endif
                </div>
                @if($slide['layout'] === 'cover')<a class="address" href="https://{{ $style->domain() }}">{{ $style->domain() }}</a>@endif
            </section>
        @empty
            <section class="slide layout-text"><div class="content"><div class="intro"><p>This deck has no slides yet.</p></div></div></section>
        @endforelse
    </main>
</body>
</html>
