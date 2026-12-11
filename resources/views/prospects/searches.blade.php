<x-layouts.app title="Prospect search log">
    <a href="{{ route('prospects.index') }}" class="text-sm text-zinc-400 hover:underline">← Prospects</a>
    <h1 class="mt-1 text-2xl font-semibold">Search log</h1>
    <p class="mt-1 text-sm text-zinc-400">The last 30 searches: the web searches they ran and every company they considered, with the reason it was kept or dropped.</p>
    <ul class="mt-4 space-y-3 text-sm">
        @forelse($runs as $run)
            @php($stalled = $run->status === \App\Models\ProspectSearchRun::STATUS_RUNNING && $run->started_at->lt(now()->subMinutes(15)))
            <li class="border border-zinc-800 bg-zinc-900 p-3">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="font-medium">{{ $run->started_at->format('D j M Y, g:i A') }}</span>
                    <span class="text-zinc-400">{{ $run->preset ? 'Preset '.$run->preset->name.': ' : '' }}{{ $run->focus ? ($run->preset ? '' : 'Focus: ').$run->focus : 'Whole profile' }}</span>
                    @if($run->status === 'failed')
                        <span class="rounded border border-red-500/40 px-1.5 text-xs text-red-400">Failed</span>
                    @elseif($stalled)
                        <span class="rounded border border-red-500/40 px-1.5 text-xs text-red-400">Did not finish</span>
                    @elseif($run->status === 'running')
                        <span class="rounded border border-amber-500/40 px-1.5 text-xs text-amber-300">Running</span>
                    @else
                        <span class="text-zinc-400">{{ count($run->candidates ?? []) }} considered · {{ $run->acceptedCount() }} added · {{ $run->rejectedCount() }} rejected</span>
                    @endif
                    @if($run->finished_at)<span class="text-xs text-zinc-500">{{ $run->started_at->diffInSeconds($run->finished_at) }} s</span>@endif
                </div>
                @if($run->error)<p class="mt-2 text-red-400">{{ $run->error }}</p>@endif
                @if($run->queries)
                    <details class="mt-2"><summary class="cursor-pointer text-zinc-400">{{ count($run->queries) }} web searches</summary>
                        <ul class="mt-1 list-disc pl-5 text-zinc-300">@foreach($run->queries as $query)<li>{{ $query }}</li>@endforeach</ul>
                    </details>
                @elseif($run->status === 'done')
                    <p class="mt-2 text-zinc-500">No web searches were recorded.</p>
                @endif
                @if($run->candidates)
                    <ul class="mt-2 divide-y divide-zinc-800 border border-zinc-800">
                        @foreach($run->candidates as $candidate)
                            <li class="flex flex-wrap gap-x-3 px-3 py-2">
                                <span class="{{ $candidate['accepted'] ? 'text-emerald-400' : 'text-zinc-500' }}">{{ $candidate['accepted'] ? 'Added' : 'Rejected' }}</span>
                                <span class="font-medium">{{ $candidate['name'] }}</span>
                                @if($candidate['website'])<span class="break-all text-zinc-400">{{ $candidate['website'] }}</span>@endif
                                @if($candidate['market'])<span class="text-zinc-400">{{ $candidate['market'] }}</span>@endif
                                @if($candidate['score'] !== null)<span class="text-zinc-400">score {{ $candidate['score'] }}</span>@endif
                                <span class="w-full text-zinc-300">{{ $candidate['reason'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @empty
            <li class="border border-zinc-800 bg-zinc-900 px-3 py-2 text-zinc-400">No searches yet.</li>
        @endforelse
    </ul>
</x-layouts.app>
