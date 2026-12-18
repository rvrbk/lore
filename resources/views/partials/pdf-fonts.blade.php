@php
    $files = ['ubuntu' => 'Ubuntu', 'noto-sans' => 'NotoSans', 'plus-jakarta-sans' => 'PlusJakartaSans', 'ibm-plex-mono' => 'IBMPlexMono', 'inter' => 'Inter'];
    $variants = ['Regular' => ['normal', 'normal'], 'Bold' => ['bold', 'normal'], 'Italic' => ['normal', 'italic'], 'BoldItalic' => ['bold', 'italic']];
@endphp
@foreach(array_unique($fonts) as $family)
    @foreach($variants as $variant => [$weight, $slant])
        @if(is_file($file = resource_path("fonts/{$family}/{$files[$family]}-{$variant}.ttf")))
@font-face { font-family: '{{ $family }}'; font-weight: {{ $weight }}; font-style: {{ $slant }}; src: url('{!! $file !!}') format('truetype'); }
        @endif
    @endforeach
@endforeach
