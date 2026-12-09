<label class="grid gap-1 text-zinc-400">Format
    <select name="format" class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm text-zinc-200">
        <option value="">Original ({{ strtoupper(pathinfo($upload->original_name, PATHINFO_EXTENSION)) }})</option>
        @foreach(\App\Services\ImageConverter::FORMATS as $format => [$extension])<option value="{{ $format }}">{{ strtoupper($extension) }}</option>@endforeach
    </select>
</label>
<label class="grid gap-1 text-zinc-400">Size
    <select name="width" class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm text-zinc-200">
        <option value="">Original size</option>
        @foreach(\App\Services\ImageConverter::WIDTHS as $width)<option value="{{ $width }}">{{ $width }} px wide</option>@endforeach
    </select>
</label>
