<x-layouts.app title="Prospects">
    @php($button = 'rounded border border-zinc-700 px-2 py-1 hover:bg-zinc-800')
    @php($field = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5')
    <h1 class="text-2xl font-semibold">Prospects</h1>
    <p class="mt-1 text-sm text-zinc-400">Possible clients for verbeek.ug, found on the web with AI and scored against your profile. Lore never contacts anyone: you send the messages.</p>
    @if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif

    <details class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3 text-sm" @if(! $profile->isComplete() || $errors->has('ideal_client')) open @endif>
        <summary class="cursor-pointer font-medium">Search profile @if(! $profile->isComplete())<span class="text-red-400">· describe the ideal client to start searching</span>@endif</summary>
        <form method="POST" action="{{ route('prospects.profile') }}" class="mt-3 grid max-w-2xl gap-3">
            @csrf @method('PUT')
            <label>Ideal client
                <textarea name="ideal_client" rows="4" maxlength="3000" placeholder="Industries, countries, company size and the problem they have" class="{{ $field }}">{{ old('ideal_client', $profile->ideal_client) }}</textarea>
            </label>
            <label>Skip
                <textarea name="exclusions" rows="2" maxlength="2000" class="{{ $field }}">{{ old('exclusions', $profile->exclusions) }}</textarea>
            </label>
            <label>Services on offer <span class="text-zinc-400">(empty uses the standard description of the verbeek.ug solutions)</span>
                <textarea name="services" rows="3" maxlength="3000" class="{{ $field }}">{{ old('services', $profile->services) }}</textarea>
            </label>
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Save profile</button></div>
        </form>
    </details>

    <form method="POST" action="{{ route('prospects.search') }}" class="mt-4 flex flex-wrap items-end gap-2 text-sm">
        @csrf
        <label class="min-w-64 flex-1">Search now <span class="text-zinc-400">(optional focus, uses API credits)</span>
            <input name="focus" maxlength="300" placeholder="e.g. NGOs in Kampala" class="{{ $field }}">
        </label>
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Search</button>
    </form>
    @error('search')<p class="mt-2 text-sm text-red-400">{{ $message }}</p>@enderror

    <label class="mt-6 block max-w-md text-sm">Find a prospect <span class="text-zinc-400">(name, industry, country, contact or summary)</span>
        <input type="search" data-prospect-filter placeholder="e.g. sacco, NL, Kampala" autocomplete="off" class="{{ $field }}">
    </label>
    <p class="mt-3 text-sm text-zinc-400">Drag a card to another column to change its stage. Won is set by converting the prospect to a client on its page.</p>
    <div class="mt-3 flex items-start gap-2 overflow-x-auto pb-3" data-prospect-board data-move-url="{{ route('prospects.move', '__ID__') }}">
        @foreach(\App\Models\Prospect::STATUSES as $status => $label)
            @php($prospects = $columns->get($status, collect()))
            @php($styles = \App\Models\Prospect::STATUS_STYLES[$status])
            <section class="min-w-44 flex-1 basis-0 border border-zinc-800 bg-zinc-950/60 p-3" data-column="{{ $status }}" data-accent="{{ $styles['accent'] }}" @if($status === 'won') data-locked @endif>
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="rounded border px-2 py-0.5 text-xs font-semibold uppercase tracking-wide {{ $styles['badge'] }}">{{ $label }}</h2>
                    <span class="text-xs text-zinc-500" data-count>{{ $prospects->count() }}</span>
                </div>
                <ul class="min-h-16 space-y-2" data-dropzone>
                    @foreach($prospects as $prospect)
                        <li @if($status !== 'won') draggable="true" @endif data-prospect-id="{{ $prospect->id }}" data-accent-class="{{ $styles['accent'] }}" data-score="{{ $prospect->fit_score ?? -1 }}" data-search="{{ \Illuminate\Support\Str::lower(collect([$prospect->name, $prospect->industry, $prospect->country, $prospect->city, $prospect->contact_name, $prospect->contact_email, $prospect->website, $prospect->summary])->filter()->implode(' ')) }}"
                            class="border border-l-4 border-zinc-700 bg-zinc-900 p-3 text-sm hover:border-zinc-500 {{ $styles['accent'] }} {{ $status === 'won' ? '' : 'cursor-grab active:cursor-grabbing' }}">
                            <div class="flex items-start justify-between gap-2">
                                <a href="{{ route('prospects.show', $prospect) }}" class="break-words font-medium underline">{{ $prospect->name }}</a>
                                <span class="font-medium">{{ $prospect->fit_score ?? '–' }}</span>
                            </div>
                            <div class="mt-1 text-xs text-zinc-400">{{ collect([$prospect->industry, $prospect->country])->filter()->implode(' · ') }}</div>
                            @if($prospect->summary)<p class="mt-1 line-clamp-2 text-xs text-zinc-400">{{ $prospect->summary }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.app>
