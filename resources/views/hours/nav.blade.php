<h1 class="text-2xl font-semibold">Hours</h1>
<nav class="mt-3 flex flex-wrap gap-4 border-b border-zinc-800 text-sm" aria-label="Hours">
    @foreach(['Overview' => ['hours.index', ['hours.index', 'hours.edit']], 'Clients' => ['hours.clients.index', ['hours.clients.*']]] as $label => [$route, $routes])
        @php($active = request()->routeIs(...$routes))
        <a href="{{ route($route) }}" @if($active) aria-current="page" @endif class="-mb-px border-b-2 pb-1 {{ $active ? 'border-indigo-400 font-semibold text-zinc-100' : 'border-transparent text-zinc-400 hover:text-zinc-100' }}">{{ $label }}</a>
    @endforeach
</nav>
@if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif
@if($errors->any())
    <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
@endif
