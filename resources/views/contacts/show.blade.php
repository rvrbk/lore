<x-layouts.app :title="$contact->name">
    @php($field = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5')
    @php($card = 'rounded-lg border border-zinc-800 p-4')
    @php($heading = 'text-xs font-semibold uppercase tracking-wide text-zinc-400')
    <a href="{{ route('contacts.index') }}" class="text-sm text-zinc-400 underline">Contacts</a>
    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
        <h1 class="text-2xl font-semibold">{{ $contact->name }}</h1>
        <span class="rounded border border-zinc-700 px-2 py-0.5 text-xs text-zinc-300">{{ \App\Models\Contact::TYPES[$contact->type] }}</span>
        @if($contact->archived_at)<span class="rounded border border-zinc-600/40 px-2 py-0.5 text-xs text-zinc-400">Archived</span>@endif
        @if($contact->client)<a href="{{ route('clients.index') }}" class="rounded border border-emerald-500/40 bg-emerald-500/15 px-2 py-0.5 text-xs text-emerald-300">Client: {{ $contact->client->name }}</a>@endif
        @if($contact->prospect)<a href="{{ route('prospects.show', $contact->prospect) }}" class="rounded border border-sky-500/40 bg-sky-500/15 px-2 py-0.5 text-xs text-sky-300">Prospect: {{ $contact->prospect->name }}</a>@endif
        <form method="POST" action="{{ route('contacts.destroy', $contact) }}" onsubmit="return confirm('Delete this contact and its interactions? Its files move to Assets, and a linked client or prospect stays.')" class="text-sm sm:ml-auto">@csrf @method('DELETE')<button class="rounded-md border border-red-500/40 px-3 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
    </div>
    @if(session('status'))<p class="mt-2 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @foreach($errors->all() as $message)<p class="mt-2 text-sm text-red-400">{{ $message }}</p>@endforeach

    <div class="mt-4 lg:grid lg:grid-cols-[minmax(0,40rem)_minmax(0,34rem)] lg:items-start lg:gap-6">
    <div class="grid gap-4">
        <form method="POST" action="{{ route('contacts.update', $contact) }}" class="{{ $card }} grid gap-3 text-sm sm:grid-cols-2">
            @csrf @method('PUT')
            <h2 class="{{ $heading }} sm:col-span-2">Details</h2>
            <label>Name<input name="name" required maxlength="200" value="{{ old('name', $contact->name) }}" class="{{ $field }}"></label>
            <label>Type<select name="type" class="{{ $field }}">@foreach(\App\Models\Contact::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', $contact->type) === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Company<input name="company" maxlength="200" value="{{ old('company', $contact->company) }}" class="{{ $field }}"></label>
            <label>Role<input name="role_title" maxlength="200" value="{{ old('role_title', $contact->role_title) }}" class="{{ $field }}"></label>
            <label>Email<input type="email" name="email" maxlength="200" value="{{ old('email', $contact->email) }}" class="{{ $field }}"></label>
            <label>Phone<input name="phone" maxlength="50" value="{{ old('phone', $contact->phone) }}" class="{{ $field }}"></label>
            <label>LinkedIn<input name="linkedin_url" maxlength="255" value="{{ old('linkedin_url', $contact->linkedin_url) }}" class="{{ $field }}"></label>
            <label>Website<input name="website" maxlength="255" value="{{ old('website', $contact->website) }}" class="{{ $field }}"></label>
            <label>Country <span class="text-zinc-400">(two letters)</span><input name="country" maxlength="2" value="{{ old('country', $contact->country) }}" class="{{ $field }}"></label>
            <label>Met via<input name="met_via" maxlength="200" value="{{ old('met_via', $contact->met_via) }}" class="{{ $field }}"></label>
            <label class="sm:col-span-2">Expertise<textarea name="expertise" rows="2" maxlength="2000" class="{{ $field }}">{{ old('expertise', $contact->expertise) }}</textarea></label>
            <label>Tags <span class="text-zinc-400">(comma separated)</span><input name="tags" maxlength="300" value="{{ old('tags', $contact->tagList()) }}" class="{{ $field }}"></label>
            <label>Follow up on <span class="text-zinc-400">(sets a reminder at 9:00)</span><input type="date" name="follow_up_on" value="{{ old('follow_up_on', $contact->follow_up_on?->toDateString()) }}" class="{{ $field }}"></label>
            <label class="sm:col-span-2">Notes<textarea name="notes" rows="4" maxlength="10000" class="{{ $field }}">{{ old('notes', $contact->notes) }}</textarea></label>
            <label class="flex items-center gap-1.5 sm:col-span-2"><input type="checkbox" name="archived" value="1" @checked(old('archived', $contact->archived_at !== null))> Archived</label>
            <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                <button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Save</button>
                @if($contact->linkedin_url)<a href="{{ \App\Models\Prospect::linkTo($contact->linkedin_url) }}" target="_blank" rel="noopener noreferrer" class="underline">LinkedIn</a>@endif
                @if($contact->email)<a href="mailto:{{ $contact->email }}" class="underline">{{ $contact->email }}</a>@endif
            </div>
        </form>
    </div>

    <div class="mt-4 grid gap-4 lg:mt-0">
        <section class="{{ $card }} text-sm">
            <h2 class="{{ $heading }}">Roles</h2>
            <div class="mt-3 grid gap-3">
                @if(! $contact->prospect)
                    <form method="POST" action="{{ route('contacts.make-prospect', $contact) }}">@csrf<button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Make prospect</button></form>
                @endif
                @if(! $contact->client)
                    <form method="POST" action="{{ route('contacts.make-client', $contact) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input name="rate" required inputmode="decimal" placeholder="Rate per hour €" aria-label="Rate per hour" class="w-36 rounded-md border border-zinc-700 px-3 py-1">
                        <button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Make client</button>
                    </form>
                @endif
                @foreach(['client' => $clients, 'prospect' => $prospects] as $role => $records)
                    @if(! $contact->{$role} && $records->isNotEmpty())
                        <form method="POST" action="{{ route('contacts.link', $contact) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="role" value="{{ $role }}">
                            <select name="record_id" aria-label="Existing {{ $role }}" class="rounded-md border border-zinc-700 px-3 py-1">@foreach($records as $record)<option value="{{ $record->id }}">{{ $record->name }}</option>@endforeach</select>
                            <button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Link existing {{ $role }}</button>
                        </form>
                    @endif
                @endforeach
            </div>
        </section>

        <section class="{{ $card }} text-sm">
            <h2 class="{{ $heading }}">Files</h2>
            <form method="POST" action="{{ route('contacts.files.store', $contact) }}" enctype="multipart/form-data" class="mt-3 grid gap-2 sm:grid-cols-2">
                @csrf
                <input type="file" name="file" required aria-label="File" class="{{ $field }} mt-0 sm:col-span-2">
                <input name="title" maxlength="200" placeholder="Title (defaults to the filename)" aria-label="Title" class="{{ $field }} mt-0 sm:col-span-2">
                <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Add file</button></div>
            </form>
            <ul class="mt-4 divide-y divide-zinc-800">
                @forelse($contact->uploads as $upload)
                    <li class="flex items-start justify-between gap-3 py-2">
                        <div class="min-w-0"><a href="{{ route('library.download', $upload) }}" target="_blank" class="break-words underline">{{ $upload->title }}</a><p class="text-zinc-400">{{ $upload->original_name }} · {{ $upload->humanSize() }} · {{ $upload->created_at->format('j M Y') }}</p>@if($upload->description)<p class="break-words">{{ $upload->description }}</p>@endif</div>
                        <form method="POST" action="{{ route('contacts.files.destroy', [$contact, $upload]) }}" onsubmit="return confirm('Remove this file for good?')">@csrf @method('DELETE')<button class="text-zinc-500 hover:text-red-400" aria-label="Remove file">✕</button></form>
                    </li>
                @empty
                    <li class="py-2 text-zinc-400">No files yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="{{ $card }} text-sm">
            <h2 class="{{ $heading }}">Interactions</h2>
            <form method="POST" action="{{ route('contacts.interactions.store', $contact) }}" class="mt-3 grid gap-2 sm:grid-cols-2">
                @csrf
                <select name="channel" aria-label="Channel" class="{{ $field }} mt-0">@foreach(\App\Models\ContactInteraction::CHANNELS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                <input type="date" name="happened_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date" class="{{ $field }} mt-0">
                <textarea name="note" required rows="2" maxlength="5000" placeholder="What was said or agreed" aria-label="Note" class="{{ $field }} mt-0 sm:col-span-2"></textarea>
                <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Log interaction</button></div>
            </form>
            <ul class="mt-4 divide-y divide-zinc-800">
                @forelse($contact->interactions as $interaction)
                    <li class="flex items-start justify-between gap-3 py-2">
                        <div class="min-w-0"><span class="text-zinc-400">{{ $interaction->happened_on->format('j M Y') }} · {{ \App\Models\ContactInteraction::CHANNELS[$interaction->channel] }}</span><p class="whitespace-pre-line break-words">{{ $interaction->note }}</p></div>
                        <form method="POST" action="{{ route('contacts.interactions.destroy', [$contact, $interaction]) }}" onsubmit="return confirm('Remove this interaction?')">@csrf @method('DELETE')<button class="text-zinc-500 hover:text-red-400" aria-label="Remove interaction">✕</button></form>
                    </li>
                @empty
                    <li class="py-2 text-zinc-400">Nothing logged yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
    </div>
</x-layouts.app>
