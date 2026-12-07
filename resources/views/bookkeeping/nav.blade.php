<div class="flex flex-wrap items-center gap-3">
    <h1 class="mr-auto text-2xl font-semibold">Bookkeeping</h1>
    <a href="{{ route('bookkeeping.invoices.create') }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">New invoice</a>
    @foreach(['income' => 'Add income', 'expense' => 'Add expense', 'journal' => 'Journal entry'] as $kind => $label)
        <a href="{{ route('bookkeeping.create', $kind) }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">{{ $label }}</a>
    @endforeach
</div>
@php($tabs = [
    'Entries' => [route('bookkeeping.index'), ['bookkeeping.index', 'bookkeeping.show']],
    'Invoices' => [route('bookkeeping.invoices.index'), ['bookkeeping.invoices.*']],
    'BTW return' => [route('bookkeeping.return', [today()->year, today()->quarter]), ['bookkeeping.return']],
    'Year report' => [route('bookkeeping.year', today()->year), ['bookkeeping.year']],
    'Accounts' => [route('bookkeeping.accounts.index'), ['bookkeeping.accounts.*']],
])
<nav class="mt-3 flex flex-wrap gap-4 border-b border-zinc-800 text-sm" aria-label="Bookkeeping">
    @foreach($tabs as $label => [$url, $routes])
        @php($active = request()->routeIs(...$routes))
        <a href="{{ $url }}" @if($active) aria-current="page" @endif class="-mb-px border-b-2 pb-1 {{ $active ? 'border-indigo-400 font-semibold text-zinc-100' : 'border-transparent text-zinc-400 hover:text-zinc-100' }}">{{ $label }}</a>
    @endforeach
</nav>
@if($errors->any())
    <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
@endif
