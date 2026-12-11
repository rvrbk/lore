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

    <details class="mt-3 rounded-lg border border-zinc-800 bg-zinc-900 p-3 text-sm" @if($errors->hasAny(['name', 'website', 'country', 'contact_email', 'contact_linkedin', 'company_linkedin'])) open @endif>
        <summary class="cursor-pointer font-medium">Add a prospect by hand</summary>
        <form method="POST" action="{{ route('prospects.store') }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2">
            @csrf
            <label class="sm:col-span-2">Company name<input name="name" required maxlength="200" value="{{ old('name') }}" class="{{ $field }}"></label>
            @error('name')<p class="text-red-400 sm:col-span-2">{{ $message }}</p>@enderror
            <label>Website<input name="website" maxlength="255" value="{{ old('website') }}" placeholder="example.com" class="{{ $field }}"></label>
            <label>Industry<input name="industry" maxlength="200" value="{{ old('industry') }}" class="{{ $field }}"></label>
            @error('website')<p class="text-red-400 sm:col-span-2">{{ $message }}</p>@enderror
            <label>Country <span class="text-zinc-400">(two letters)</span><input name="country" maxlength="2" value="{{ old('country') }}" placeholder="UG" class="{{ $field }}"></label>
            <label>City<input name="city" maxlength="200" value="{{ old('city') }}" class="{{ $field }}"></label>
            @error('country')<p class="text-red-400 sm:col-span-2">{{ $message }}</p>@enderror
            <label>Contact name<input name="contact_name" maxlength="200" value="{{ old('contact_name') }}" class="{{ $field }}"></label>
            <label>Contact role<input name="contact_role" maxlength="200" value="{{ old('contact_role') }}" class="{{ $field }}"></label>
            <label>Contact email<input type="email" name="contact_email" maxlength="200" value="{{ old('contact_email') }}" class="{{ $field }}"></label>
            <label>Contact LinkedIn<input name="contact_linkedin" maxlength="255" value="{{ old('contact_linkedin') }}" class="{{ $field }}"></label>
            <label class="sm:col-span-2">Company LinkedIn<input name="company_linkedin" maxlength="255" value="{{ old('company_linkedin') }}" class="{{ $field }}"></label>
            @foreach(['contact_email', 'contact_linkedin', 'company_linkedin'] as $key)@error($key)<p class="text-red-400 sm:col-span-2">{{ $message }}</p>@enderror @endforeach
            <label class="sm:col-span-2">What they do<textarea name="summary" rows="2" maxlength="2000" class="{{ $field }}">{{ old('summary') }}</textarea></label>
            <label class="sm:col-span-2">Notes<textarea name="notes" rows="2" maxlength="5000" class="{{ $field }}">{{ old('notes') }}</textarea></label>
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Add prospect</button></div>
        </form>
    </details>

    <form method="POST" action="{{ route('prospects.search') }}" class="mt-4 flex flex-wrap items-end gap-2 text-sm">
        @csrf
        @if($presets->isNotEmpty())
            <label class="min-w-48">Preset
                <select name="preset_id" class="{{ $field }}">
                    <option value="">None: use the focus</option>
                    @foreach($presets as $preset)<option value="{{ $preset->id }}">{{ $preset->name }}</option>@endforeach
                </select>
            </label>
        @endif
        <label class="min-w-64 flex-1">Search now <span class="text-zinc-400">(optional focus, uses API credits; a preset replaces it)</span>
            <input name="focus" maxlength="300" placeholder="e.g. NGOs in Kampala" class="{{ $field }}">
        </label>
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Search</button>
    </form>
    @error('search')<p class="mt-2 text-sm text-red-400">{{ $message }}</p>@enderror
    <details class="mt-3 rounded-lg border border-zinc-800 bg-zinc-900 p-3 text-sm">
        <summary class="cursor-pointer font-medium">Search presets <span class="text-zinc-400">· {{ $presets->count() }}</span></summary>
        @if($profile->isComplete() && $presets->isNotEmpty() && $presets->where('generated', true)->isNotEmpty() && $profile->updated_at->gt($presets->where('generated', true)->max('created_at')))
            <p class="mt-2 text-amber-300">The profile changed after these presets were made. Make them again to keep them in step.</p>
        @endif
        <ul class="mt-3 divide-y divide-zinc-800 border border-zinc-800">
            @forelse($presets as $preset)
                <li class="flex flex-wrap items-start gap-x-3 gap-y-1 px-3 py-2">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $preset->name }} @if($preset->generated)<span class="text-xs font-normal text-zinc-500">from the profile</span>@endif</div>
                        <div class="text-zinc-400">{{ $preset->focus }}</div>
                        <div class="text-xs text-zinc-500">
                            @if($preset->lastRun)
                                Last ran {{ $preset->lastRun->started_at->format('j M Y, g:i A') }}: {{ $preset->lastRun->status === 'done' ? $preset->lastRun->acceptedCount().' added, '.$preset->lastRun->rejectedCount().' rejected' : $preset->lastRun->status }}
                            @else
                                Never ran
                            @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('prospects.presets.destroy', $preset) }}">@csrf @method('DELETE')<button class="rounded border border-red-500/40 px-2 py-1 text-red-400 hover:bg-red-500/10">Remove</button></form>
                </li>
            @empty
                <li class="px-3 py-2 text-zinc-400">No presets yet.</li>
            @endforelse
        </ul>
        <div class="mt-3 flex flex-wrap items-end gap-3">
            <form method="POST" action="{{ route('prospects.presets.generate') }}" onsubmit="return confirm('Replace the presets made from the profile? This uses API credits.')">@csrf<button class="{{ $button }}">Make presets from the profile</button></form>
        </div>
        <form method="POST" action="{{ route('prospects.presets.store') }}" class="mt-3 grid max-w-2xl gap-2 sm:grid-cols-[12rem_1fr_auto] sm:items-end">
            @csrf
            <label>Name<input name="name" required maxlength="60" class="{{ $field }}"></label>
            <label>Focus<input name="focus" required maxlength="300" class="{{ $field }}"></label>
            <button class="{{ $button }}">Add preset</button>
        </form>
    </details>
    <p class="mt-2 text-sm"><a href="{{ route('prospects.searches') }}" class="text-zinc-400 underline hover:text-zinc-200">Search log</a> <span class="text-zinc-500">· what each search asked, considered and rejected</span></p>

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
