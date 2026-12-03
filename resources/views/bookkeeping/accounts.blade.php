@php($input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
<x-layouts.app title="Accounts">
    @include('bookkeeping.nav')
    <h2 class="mt-6 text-lg font-semibold">Accounts</h2>
    <ul class="mt-3 max-w-2xl space-y-2">
        @foreach($accounts as $account)
            <li>
                <form method="POST" action="{{ route('bookkeeping.accounts.rename', $account) }}" class="flex items-center gap-2 text-sm">
                    @csrf
                    <span class="w-16">{{ $account->code }}</span>
                    <input name="name" value="{{ $account->name }}" aria-label="Name of account {{ $account->code }}" required maxlength="100" class="{{ $input }} flex-1">
                    <span class="w-20 text-zinc-400">{{ \App\Models\LedgerAccount::TYPES[$account->type] }}</span>
                    <button class="{{ $input }}">Rename</button>
                </form>
            </li>
        @endforeach
    </ul>
    <h3 class="mt-6 font-semibold">Add an account</h3>
    <form method="POST" action="{{ route('bookkeeping.accounts.store') }}" class="mt-2 flex flex-wrap gap-2">
        @csrf
        <input name="code" value="{{ old('code') }}" placeholder="Code" required class="{{ $input }} w-24">
        <input name="name" value="{{ old('name') }}" placeholder="Name" required class="{{ $input }}">
        <select name="type" aria-label="Type" class="{{ $input }}">
            @foreach(\App\Models\LedgerAccount::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', 'expense') === $key)>{{ $label }}</option>@endforeach
        </select>
        <button class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Add</button>
    </form>
</x-layouts.app>
