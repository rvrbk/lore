<x-layouts.app title="Taxes">
    @php
        $input = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
        $button = 'rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700';
        $periods = [1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4', 0 => 'Whole year'];
    @endphp
    <h1 class="text-2xl font-semibold">Taxes</h1>
    <p class="mt-1 text-sm text-zinc-400">Your copies of what you filed with the Belastingdienst, per year and quarter.</p>
    @if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @if($errors->any())
        <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif

    <nav class="mt-4 flex flex-wrap gap-4 border-b border-zinc-800 text-sm" aria-label="Years">
        @foreach($years as $option)
            <a href="{{ route('taxes.index', ['year' => $option]) }}" @if($option === $year) aria-current="page" @endif class="-mb-px border-b-2 pb-1 {{ $option === $year ? 'border-indigo-400 font-semibold text-zinc-100' : 'border-transparent text-zinc-400 hover:text-zinc-100' }}">{{ $option }}</a>
        @endforeach
    </nav>

    @foreach($periods as $quarter => $label)
        @php($yearly = $quarter === 0)
        <section class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-4" aria-label="{{ $label }} {{ $year }}">
            <h2 class="font-semibold">{{ $label }} {{ $year }}</h2>
            <ul class="mt-2 space-y-1 text-sm">
                @forelse($documents->get($quarter, collect()) as $document)
                    <li class="flex flex-wrap items-center gap-3">
                        <span class="w-44 text-zinc-400">{{ $document->kindLabel() }}</span>
                        <a href="{{ route('taxes.show', $document) }}" class="mr-auto underline">{{ $document->original_name }}</a>
                        <span class="text-zinc-500">{{ $document->created_at->format('j M Y') }}</span>
                        <form method="POST" action="{{ route('taxes.destroy', $document) }}" onsubmit="return confirm('Remove this file?')">
                            @csrf
                            <button class="text-zinc-400 hover:text-red-400">Remove</button>
                        </form>
                    </li>
                @empty
                    <li class="text-zinc-500">Nothing filed yet.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('taxes.store') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-2">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="quarter" value="{{ $quarter }}">
                <select name="kind" aria-label="Kind of document for {{ $label }}" class="{{ $input }}">
                    @foreach($kinds as $key => $name)
                        @if(in_array($key, $yearlyKinds, true) === $yearly)<option value="{{ $key }}">{{ $name }}</option>@endif
                    @endforeach
                </select>
                <input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.webp" aria-label="File for {{ $label }}" class="text-sm">
                <button class="{{ $button }}">Add</button>
            </form>
        </section>
    @endforeach
</x-layouts.app>
