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

    <nav class="mt-6 flex flex-wrap gap-1 text-sm">
        <a href="{{ route('prospects.index') }}" class="{{ $button }} {{ $status ? '' : 'bg-zinc-800' }}">All</a>
        @foreach(\App\Models\Prospect::STATUSES as $key => $label)
            <a href="{{ route('prospects.index', ['status' => $key]) }}" class="rounded border px-2 py-1 {{ \App\Models\Prospect::STATUS_STYLES[$key]['badge'] }} {{ $status === $key ? 'ring-1 ring-current' : 'opacity-70 hover:opacity-100' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <ul class="mt-3 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
        @forelse($prospects as $prospect)
            @php($styles = \App\Models\Prospect::STATUS_STYLES[$prospect->status])
            <li class="flex flex-wrap items-start justify-between gap-3 border-l-4 px-3 py-2 {{ $styles['accent'] }}">
                <div class="min-w-0 flex-1">
                    <a href="{{ route('prospects.show', $prospect) }}" class="font-medium underline">{{ $prospect->name }}</a>
                    <span class="text-zinc-400">· {{ collect([$prospect->industry, $prospect->country])->filter()->implode(' · ') }}</span>
                    @if($prospect->summary)<p class="text-zinc-400">{{ $prospect->summary }}</p>@endif
                </div>
                <div class="flex flex-col items-end gap-1">
                    <div class="font-medium">{{ $prospect->fit_score ?? '–' }}</div>
                    <span class="rounded border px-2 py-0.5 text-xs {{ $styles['badge'] }}">{{ \App\Models\Prospect::STATUSES[$prospect->status] }}</span>
                </div>
            </li>
        @empty
            <li class="px-3 py-2 text-zinc-400">Nothing yet. Describe the ideal client above and start a search, or ask Claude to add one.</li>
        @endforelse
    </ul>
</x-layouts.app>
