@props(['src', 'alt', 'width' => null, 'height' => null, 'lazy' => false])
<span class="relative block animate-pulse overflow-hidden rounded border border-zinc-700 bg-zinc-800" @if($width && $height) style="aspect-ratio: {{ $width }} / {{ $height }}; width: {{ $width }}px; max-width: 100%" @endif>
    <span class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
        <span class="size-6 animate-spin rounded-full border-2 border-zinc-600 border-t-indigo-500"></span>
    </span>
    <img src="{{ $src }}" alt="{{ $alt }}" @if($lazy) loading="lazy" @endif
        onload="this.classList.remove('opacity-0');this.parentElement.classList.remove('animate-pulse');this.previousElementSibling.remove()"
        onerror="this.parentElement.classList.remove('animate-pulse');this.previousElementSibling.remove()"
        {{ $attributes->merge(['class' => 'relative block w-full opacity-0 transition-opacity duration-300']) }}>
</span>
