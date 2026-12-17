<x-layouts.app title="Contacts">
    @php($field = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5')
    @php($filter = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
    <h1 class="text-2xl font-semibold">Contacts</h1>
    <p class="mt-1 text-sm text-zinc-400">The people in your business network: partners, consultants, suppliers, people you met on LinkedIn or at events. A contact can also be a client or a prospect; it is still one person.</p>
    @if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif

    <details class="mt-4 rounded-lg border border-zinc-800 bg-zinc-900 p-3 text-sm" @if($errors->any()) open @endif>
        <summary class="cursor-pointer font-medium">Add a contact</summary>
        <form method="POST" action="{{ route('contacts.store') }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2">
            @csrf
            <label>Name<input name="name" required maxlength="200" value="{{ old('name') }}" class="{{ $field }}"></label>
            <label>Type
                <select name="type" class="{{ $field }}">@foreach(\App\Models\Contact::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', 'network') === $key)>{{ $label }}</option>@endforeach</select>
            </label>
            <label>Company<input name="company" maxlength="200" value="{{ old('company') }}" class="{{ $field }}"></label>
            <label>Role<input name="role_title" maxlength="200" value="{{ old('role_title') }}" placeholder="Business consultant" class="{{ $field }}"></label>
            <label>Email<input type="email" name="email" maxlength="200" value="{{ old('email') }}" class="{{ $field }}"></label>
            <label>Phone<input name="phone" maxlength="50" value="{{ old('phone') }}" class="{{ $field }}"></label>
            <label>LinkedIn<input name="linkedin_url" maxlength="255" value="{{ old('linkedin_url') }}" placeholder="https://www.linkedin.com/in/…" class="{{ $field }}"></label>
            <label>Website<input name="website" maxlength="255" value="{{ old('website') }}" class="{{ $field }}"></label>
            <label>Country <span class="text-zinc-400">(two letters)</span><input name="country" maxlength="2" value="{{ old('country') }}" class="{{ $field }}"></label>
            <label>Met via<input name="met_via" maxlength="200" value="{{ old('met_via') }}" placeholder="LinkedIn, Meetup…" class="{{ $field }}"></label>
            <label class="sm:col-span-2">Expertise<textarea name="expertise" rows="2" maxlength="2000" class="{{ $field }}">{{ old('expertise') }}</textarea></label>
            <label>Tags <span class="text-zinc-400">(comma separated)</span><input name="tags" maxlength="300" value="{{ old('tags') }}" class="{{ $field }}"></label>
            <label>Follow up on<input type="date" name="follow_up_on" value="{{ old('follow_up_on') }}" class="{{ $field }}"></label>
            <label class="sm:col-span-2">Notes<textarea name="notes" rows="2" maxlength="10000" class="{{ $field }}">{{ old('notes') }}</textarea></label>
            @foreach(['name', 'type', 'email', 'linkedin_url', 'country', 'follow_up_on'] as $key)@error($key)<p class="text-red-400 sm:col-span-2">{{ $message }}</p>@enderror @endforeach
            <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Add contact</button></div>
        </form>
    </details>

    <form method="GET" action="{{ route('contacts.index') }}" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, company, email" aria-label="Search" class="{{ $filter }}">
        <select name="type" aria-label="Type" class="{{ $filter }}"><option value="">Any type</option>@foreach(\App\Models\Contact::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? null) === $key)>{{ $label }}</option>@endforeach</select>
        <select name="role" aria-label="Role" class="{{ $filter }}">
            <option value="">Client or not</option>
            <option value="client" @selected(($filters['role'] ?? null) === 'client')>Clients</option>
            <option value="prospect" @selected(($filters['role'] ?? null) === 'prospect')>Prospects</option>
            <option value="none" @selected(($filters['role'] ?? null) === 'none')>Neither</option>
        </select>
        @if($tags->isNotEmpty())
            <select name="tag" aria-label="Tag" class="{{ $filter }}"><option value="">Any tag</option>@foreach($tags as $tag)<option value="{{ $tag->name }}" @selected(($filters['tag'] ?? null) === $tag->name)>#{{ $tag->name }}</option>@endforeach</select>
        @endif
        <label class="flex items-center gap-1.5"><input type="checkbox" name="due" value="1" @checked($filters['due'] ?? false)> Follow-up due</label>
        <label class="flex items-center gap-1.5"><input type="checkbox" name="archived" value="1" @checked($filters['archived'] ?? false)> Archived</label>
        <button class="{{ $filter }} hover:bg-zinc-800">Filter</button>
    </form>

    <ul class="mt-4 divide-y divide-zinc-800 border border-zinc-800 bg-zinc-900 text-sm">
        @forelse($contacts as $contact)
            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                <a href="{{ route('contacts.show', $contact) }}" class="font-medium hover:underline">{{ $contact->name }}</a>
                <span class="text-zinc-400">{{ collect([$contact->role_title, $contact->company])->filter()->implode(' · ') }}</span>
                <span class="rounded border border-zinc-700 px-1.5 py-0.5 text-xs text-zinc-300">{{ \App\Models\Contact::TYPES[$contact->type] }}</span>
                @if($contact->client)<span class="rounded border border-emerald-500/40 bg-emerald-500/15 px-1.5 py-0.5 text-xs text-emerald-300">client</span>@endif
                @if($contact->prospect)<span class="rounded border border-sky-500/40 bg-sky-500/15 px-1.5 py-0.5 text-xs text-sky-300">prospect</span>@endif
                @foreach($contact->tags as $tag)@include('partials.tag-chip', ['tag' => $tag])@endforeach
                @if($contact->follow_up_on)
                    <span class="ml-auto {{ $contact->follow_up_on->lte(today()) ? 'text-amber-300' : 'text-zinc-400' }}">follow up {{ $contact->follow_up_on->format('j M Y') }}</span>
                @endif
            </li>
        @empty
            <li class="px-3 py-3 text-zinc-400">No contacts here yet.</li>
        @endforelse
    </ul>
</x-layouts.app>
