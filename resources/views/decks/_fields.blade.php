<div class="flex flex-wrap gap-2">
    <label class="flex items-center gap-2">Layout
        <select name="layout" class="rounded-md border border-zinc-700 bg-zinc-900 px-2 py-1.5">
            @foreach(\App\Support\SlideRenderer::LAYOUTS as $layout)<option value="{{ $layout }}" @selected($layout === ($slide?->layout ?? 'text'))>{{ ucfirst($layout) }}</option>@endforeach
        </select>
    </label>
    <label class="flex items-center gap-2">From ledger
        <select name="ledger_entry_id" class="rounded-md border border-zinc-700 bg-zinc-900 px-2 py-1.5">
            <option value="">None</option>
            @foreach($entries as $entry)<option value="{{ $entry->id }}" @selected($entry->id === $slide?->ledger_entry_id)>{{ $entry->title }}</option>@endforeach
        </select>
    </label>
</div>
<textarea name="body" rows="{{ $slide?->body ? min(12, substr_count($slide->body, "\n") + 2) : 2 }}" placeholder="This slide's own text (optional)" aria-label="Slide text" class="w-full rounded-md border border-zinc-700 px-3 py-2 font-mono">{{ $slide?->body }}</textarea>
