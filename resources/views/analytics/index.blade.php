<x-layouts.app title="Analytics">
    <h1 class="text-2xl font-semibold">Analytics</h1>
    <p class="mt-2 text-sm text-zinc-400">Add a site once to monitor its uptime, show its Google Analytics on Home. The service account must be a Viewer on each property.</p>

    @unless($hasCredentials)
        <p class="mt-4 border border-red-500/50 bg-zinc-900 p-3 text-sm text-red-400">No service account key found. Set <code>GA_CREDENTIALS</code> in the server's .env to the path of the JSON key.</p>
    @endunless

    <details class="mt-5 border border-zinc-800 bg-zinc-900 p-3" @if($errors->any()) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Add a site</summary>
        <div class="mt-3">@include('partials.site-form')</div>
    </details>

    @if($sites->isNotEmpty())
        <ul class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($sites as $site)
                @php($stats = collect($analytics ?? [])->firstWhere('name', $site->name))
                <li class="border border-zinc-800 bg-zinc-900 p-3">
                    @if($stats)
                        @include('partials.analytics-tile', ['site' => $stats])
                    @else
                        <div class="truncate text-sm font-medium text-zinc-100">{{ $site->name }}</div>
                        <p class="mt-2 text-xs text-zinc-400">{{ $configured ? 'No data yet.' : 'Waiting for the service account key.' }}</p>
                    @endif
                    <div class="mt-3 flex items-center justify-between border-t border-zinc-800 pt-2 text-xs text-zinc-500">
                        <span>Property {{ $site->property_id }}</span>
                        <form method="POST" action="{{ route('analytics.destroy', $site) }}" onsubmit="return confirm('Remove {{ e($site->name) }}?')">@csrf @method('DELETE')<button class="text-red-400 hover:underline">Remove</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-6 text-sm text-zinc-400">No properties yet. Add the first one above.</p>
    @endif

    @if($analytics)
        <div class="mt-6">@include('partials.world-map')</div>
    @endif

    @if($searchSites->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-1 text-sm font-semibold uppercase tracking-wide text-zinc-400">Google Search <span class="ml-2 normal-case">last {{ \App\Services\SearchConsole::DAYS }} days</span></h2>
            <ul class="grid gap-3 lg:grid-cols-2">
                @foreach($searchSites->whereNotNull('report') as $row)
                    @php($report = $row['report'])
                    <li>
                        <div class="mb-1 truncate text-sm font-medium text-zinc-100">{{ $row['monitor']->name }} <span class="text-xs font-normal text-zinc-500">{{ $report['property'] }}</span></div>
                        @include('partials.search-console-detail')
                    </li>
                @endforeach
            </ul>
            @if($searchSites->whereNull('report')->isNotEmpty())
                <p class="mt-3 text-xs text-zinc-500">Not found in Search Console, or no answer yet: {{ $searchSites->whereNull('report')->map(fn ($row) => $row['monitor']->name)->implode(', ') }}. Add the service account as a user on each property.</p>
            @endif
        </section>
    @endif

    <section class="mt-8">
        <h2 class="mb-1 text-sm font-semibold uppercase tracking-wide text-zinc-400">Prompt a Tool usage <span class="ml-2 normal-case">AI calls, last {{ $promptATool ? count($promptATool['daily']) : 30 }} days</span></h2>
        @if($promptATool)
            <div class="border border-zinc-800 bg-zinc-900 p-3 text-sm">
                <div class="mb-1 text-xs text-zinc-400">AI calls per day (each one costs a Mistral request)</div>
                @include('partials.trend', ['values' => $promptATool['daily'], 'label' => 'Prompt a Tool AI calls per day'])
                <dl class="mt-3 grid grid-cols-2 gap-2 text-xs text-zinc-400 sm:grid-cols-3 lg:grid-cols-6">
                    <div><dd class="text-xl font-semibold text-indigo-400">{{ number_format($promptATool['total']) }}</dd><dt>Total calls</dt></div>
                    @foreach(\App\Services\PromptATool::KINDS as $kind => $label)
                        <div><dd class="text-xl font-semibold text-zinc-100">{{ number_format($promptATool['kinds'][$kind] ?? 0) }}</dd><dt>{{ $label }}</dt></div>
                    @endforeach
                    <div><dd class="text-xl font-semibold text-zinc-100">{{ number_format($promptATool['mcp']) }}</dd><dt>Via MCP</dt></div>
                </dl>
                <div class="mt-4 text-xs text-zinc-400">Active accounts, last {{ count($promptATool['daily']) }} days</div>
                @forelse($promptATool['accounts'] as $account)
                    <div class="mt-1 flex flex-wrap items-baseline gap-x-3 border-t border-zinc-800 pt-1 text-xs">
                        <span class="font-medium text-zinc-100">{{ $account['name'] }}</span>
                        <span class="text-zinc-500">{{ $account['email'] }}</span>
                        <span class="text-zinc-400">{{ $account['generations'] }} saved {{ \Illuminate\Support\Str::plural('generation', $account['generations']) }}{{ $account['mcp'] ? ' · MCP' : '' }}</span>
                        <span class="ml-auto text-zinc-500" title="{{ $account['last_active']->toDayDateTimeString() }}">{{ $account['last_active']->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="mt-1 text-xs text-zinc-500">No signed-in account has been active yet.</p>
                @endforelse
            </div>
        @else
            <p class="text-xs text-zinc-500">{{ $promptAToolConfigured ? 'Prompt a Tool did not answer. Check that its LORE_API_TOKEN matches PROMPT_A_TOOL_TOKEN here.' : 'Set PROMPT_A_TOOL_URL and PROMPT_A_TOOL_TOKEN in the server\'s .env to show how often Prompt a Tool is used.' }}</p>
        @endif
    </section>

</x-layouts.app>
