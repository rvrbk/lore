<div class="flex flex-wrap items-center gap-3 print:hidden">
    <h1 class="mr-auto text-2xl font-semibold">Bookkeeping</h1>
    @foreach(['income' => 'Add income', 'expense' => 'Add expense', 'journal' => 'Journal entry'] as $kind => $label)
        <a href="{{ route('bookkeeping.create', $kind) }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">{{ $label }}</a>
    @endforeach
</div>
<nav class="mt-3 flex flex-wrap gap-4 text-sm print:hidden">
    <a href="{{ route('bookkeeping.index') }}" class="hover:underline">Entries</a>
    <a href="{{ route('bookkeeping.return', [today()->year, today()->quarter]) }}" class="hover:underline">BTW return</a>
    <a href="{{ route('bookkeeping.year', today()->year) }}" class="hover:underline">Year report</a>
    <a href="{{ route('bookkeeping.accounts.index') }}" class="hover:underline">Accounts</a>
</nav>
@if($errors->any())
    <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
@endif
