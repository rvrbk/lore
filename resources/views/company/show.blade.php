<x-layouts.app title="Company">
    @php($input = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    @php($copy = 'shrink-0 rounded border border-zinc-700 px-2 py-1 text-xs hover:bg-zinc-800')
    <div class="max-w-3xl">
        <h1 class="text-2xl font-semibold text-zinc-100">Company</h1>
        <p class="mt-1 text-sm text-zinc-400">Your business details, ready to copy into supplier accounts and forms.</p>

        @foreach(\App\Models\CompanyProfile::SECTIONS as $section => $fields)
            @php($filled = array_filter($fields, fn ($field) => filled($company->$field), ARRAY_FILTER_USE_KEY))
            @if($filled)
                <section class="mt-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">{{ $section }}</h2>
                        @if($section === 'Address')<button type="button" data-copy-value="{{ $company->address() }}" class="{{ $copy }}">Copy full address</button>@endif
                    </div>
                    <dl class="mt-2 divide-y divide-zinc-800 border border-zinc-800">
                        @foreach($filled as $field => $label)
                            <div class="flex items-center gap-3 px-3 py-2 text-sm">
                                <div class="min-w-0 flex-1 sm:flex sm:gap-3">
                                    <dt class="text-zinc-400 sm:w-56 sm:shrink-0">{{ $label }}</dt>
                                    <dd class="break-words text-zinc-100">
                                        {{ $company->$field }}
                                        @isset(\App\Models\CompanyProfile::HINTS[$field])<span class="block text-xs text-zinc-500">{{ \App\Models\CompanyProfile::HINTS[$field] }}</span>@endisset
                                    </dd>
                                </div>
                                <button type="button" data-copy-value="{{ $company->$field }}" aria-label="Copy {{ $label }}" class="{{ $copy }}">Copy</button>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif
        @endforeach

        @if($company->notes)
            <section class="mt-6">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">Notes</h2>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $company->notes }}</p>
            </section>
        @endif

        <details class="mt-8" @if(! $company->exists || $errors->any()) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-zinc-100">Edit details</summary>
            <form method="POST" action="{{ route('company.update') }}" class="mt-3 space-y-5">
                @csrf
                @method('PUT')
                @if($errors->any())
                    <ul role="alert" class="text-sm text-red-300">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @endif
                @foreach(\App\Models\CompanyProfile::SECTIONS as $section => $fields)
                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-400">{{ $section }}</legend>
                        @foreach($fields as $field => $label)
                            <label class="block text-sm text-zinc-400">{{ $label }}
                                <input name="{{ $field }}" value="{{ old($field, $company->$field) }}" maxlength="200" class="{{ $input }}">
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <label class="block text-sm text-zinc-400">Notes
                    <textarea name="notes" rows="4" maxlength="5000" class="{{ $input }}">{{ old('notes', $company->notes) }}</textarea>
                </label>
                <button class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save</button>
            </form>
        </details>
    </div>
</x-layouts.app>
