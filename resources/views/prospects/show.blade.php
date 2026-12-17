<x-layouts.app :title="$prospect->name">
    @php($field = 'mt-1 w-full rounded-md border border-zinc-700 px-3 py-1.5')
    @php($card = 'rounded-lg border border-zinc-800 p-4')
    @php($heading = 'text-xs font-semibold uppercase tracking-wide text-zinc-400')
    <a href="{{ route('prospects.index') }}" class="text-sm text-zinc-400 underline">Prospects</a>
    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
        <h1 class="text-2xl font-semibold">{{ $prospect->name }}</h1>
        <span class="rounded border px-2 py-0.5 text-xs {{ \App\Models\Prospect::STATUS_STYLES[$prospect->status]['badge'] }}">{{ \App\Models\Prospect::STATUSES[$prospect->status] }}</span>
        @if($prospect->fit_score !== null)<span class="text-sm text-zinc-400">fit {{ $prospect->fit_score }}</span>@endif
        <div class="flex flex-wrap items-start gap-2 text-sm sm:ml-auto">
            <form method="POST" action="{{ route('prospects.draft', $prospect) }}" onsubmit="return confirm('Replace the message with a new draft?')">@csrf<button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Write a new draft</button></form>
            @if($prospect->client_id !== null)<a href="{{ route('clients.index') }}" class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">This is a client</a>@endif
            <form method="POST" action="{{ route('prospects.destroy', $prospect) }}" onsubmit="return confirm('Delete this prospect and its contact details?')">@csrf @method('DELETE')<button class="rounded-md border border-red-500/40 px-3 py-1 text-red-400 hover:bg-red-500/10">Delete</button></form>
        </div>
    </div>
    @if(session('status'))<p class="mt-2 text-sm text-emerald-400">{{ session('status') }}</p>@endif
    @error('draft')<p class="mt-2 text-sm text-red-400">{{ $message }}</p>@enderror

    <div class="mt-4 lg:grid lg:grid-cols-[minmax(0,40rem)_minmax(0,34rem)] lg:items-start lg:gap-6">
    <div class="grid gap-4">
        <section class="{{ $card }}">
            <h2 class="{{ $heading }}">About</h2>
            <dl class="mt-3 grid gap-1 text-sm">
            @foreach(['Website' => $prospect->website, 'Where' => collect([$prospect->city, $prospect->country])->filter()->implode(', '), 'Industry' => $prospect->industry, 'Contact' => collect([$prospect->contact_name, $prospect->contact_role])->filter()->implode(' · '), 'Email' => $prospect->contact_email, 'LinkedIn' => $prospect->contact_linkedin, 'Company page' => $prospect->company_linkedin, 'Lead with' => $prospect->solution, 'Found via' => $prospect->source_url ?? $prospect->source] as $label => $value)
                @if(filled($value))
                    @php($href = match($label) { 'Website' => \App\Models\Prospect::linkTo($value), 'Found via' => $prospect->source_url ? \App\Models\Prospect::linkTo($value) : null, 'Email' => 'mailto:'.$value, 'LinkedIn', 'Company page' => \App\Models\Prospect::linkTo($value), default => null })
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-zinc-400">{{ $label }}</dt><dd class="min-w-0 break-words">@if($href)<a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="underline">{{ $value }}</a>@else{{ $value }}@endif</dd></div>
                @endif
            @endforeach
            </dl>
            @if($prospect->summary)<p class="mt-4 text-sm">{{ $prospect->summary }}</p>@endif
            @if($prospect->fit_reasons)
                <ul class="mt-2 list-disc pl-5 text-sm text-zinc-300">@foreach($prospect->fit_reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
            @endif
            @if($prospect->suggested_angle)<p class="mt-3 border-l-2 border-zinc-700 pl-3 text-sm text-zinc-400">Angle: {{ $prospect->suggested_angle }}</p>@endif
        </section>

        <form method="POST" action="{{ route('prospects.update', $prospect) }}" class="grid gap-4 text-sm">
            @csrf @method('PUT')
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">Contact</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="sm:col-span-2">Status
                        @if($prospect->status === 'won')
                            <input value="Won" disabled class="{{ $field }}">
                            <input type="hidden" name="status" value="won">
                        @else
                            <select name="status" class="{{ $field }}">
                                @foreach(array_diff_key(\App\Models\Prospect::STATUSES, ['won' => 1]) as $key => $label)<option value="{{ $key }}" @selected(old('status', $prospect->status) === $key)>{{ $label }}</option>@endforeach
                            </select>
                        @endif
                    </label>
                    <label>Contact name<input name="contact_name" maxlength="200" value="{{ old('contact_name', $prospect->contact_name) }}" class="{{ $field }}"></label>
                    <label>Contact role<input name="contact_role" maxlength="200" value="{{ old('contact_role', $prospect->contact_role) }}" class="{{ $field }}"></label>
                    <label>Email<input type="email" name="contact_email" maxlength="200" value="{{ old('contact_email', $prospect->contact_email) }}" class="{{ $field }}">@error('contact_email')<span class="text-red-400">{{ $message }}</span>@enderror</label>
                    <label>LinkedIn profile<input name="contact_linkedin" maxlength="255" placeholder="https://www.linkedin.com/in/…" value="{{ old('contact_linkedin', $prospect->contact_linkedin) }}" class="{{ $field }}">@error('contact_linkedin')<span class="text-red-400">{{ $message }}</span>@enderror</label>
                    <label class="sm:col-span-2">LinkedIn company page<input name="company_linkedin" maxlength="255" placeholder="https://www.linkedin.com/company/…" value="{{ old('company_linkedin', $prospect->company_linkedin) }}" class="{{ $field }}">@error('company_linkedin')<span class="text-red-400">{{ $message }}</span>@enderror</label>
                </div>
                @error('status')<p class="mt-2 text-red-400">{{ $message }}</p>@enderror
            </section>

            <details class="{{ $card }}" @if($prospect->status !== 'contacted' && $prospect->messages->isEmpty() || $errors->has('outreach_subject') || $errors->has('outreach_draft')) open @endif>
                <summary class="{{ $heading }} cursor-pointer">Outreach draft <span class="font-normal normal-case tracking-normal">(send it yourself, then set the status to Contacted)</span></summary>
                <div class="mt-3 grid gap-3">
                    <label>Subject
                        <input name="outreach_subject" maxlength="200" value="{{ old('outreach_subject', $prospect->outreach_subject) }}" class="{{ $field }}">
                    </label>
                    <label>Message
                        <textarea name="outreach_draft" rows="9" maxlength="5000" class="{{ $field }}">{{ old('outreach_draft', $prospect->outreach_draft) }}</textarea>
                    </label>
                    <div class="flex flex-wrap gap-2">
                        @if($prospect->outreach_subject)<button type="button" data-copy-value="{{ $prospect->outreach_subject }}" class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Copy subject</button>@endif
                        @if($prospect->outreach_draft)<button type="button" data-copy-paragraphs data-copy-value="{{ $prospect->outreach_draft }}" class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Copy message</button>@endif
                    </div>
                </div>
            </details>

            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">Notes</h2>
                <textarea name="notes" rows="3" maxlength="5000" aria-label="Notes" class="{{ $field }}">{{ old('notes', $prospect->notes) }}</textarea>
            </section>

            <div><button class="rounded-md bg-indigo-600 px-5 py-1.5 font-medium text-white hover:bg-indigo-700">Save</button></div>
        </form>

        @if($prospect->contact || $contacts->isNotEmpty())
            <section class="{{ $card }} text-sm">
                <h2 class="{{ $heading }}">Business contact</h2>
                <form method="POST" action="{{ route('prospects.contact', $prospect) }}" class="mt-3 flex flex-wrap items-center gap-2">
                    @csrf
                    @if($prospect->contact)
                        <a href="{{ route('contacts.show', $prospect->contact) }}" class="underline">{{ $prospect->contact->name }}</a>
                        <input type="hidden" name="contact_id" value="">
                        <button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Unlink</button>
                    @else
                        <select name="contact_id" required aria-label="Contact" class="rounded-md border border-zinc-700 px-3 py-1"><option value="">Choose a contact</option>@foreach($contacts as $contact)<option value="{{ $contact->id }}">{{ $contact->name }}@if($contact->company) · {{ $contact->company }}@endif</option>@endforeach</select>
                        <button class="rounded-md border border-zinc-700 px-3 py-1 hover:bg-zinc-800">Link contact</button>
                    @endif
                </form>
            </section>
        @endif

        @if($prospect->client_id === null)
            <form method="POST" action="{{ route('prospects.convert', $prospect) }}" class="{{ $card }} flex flex-wrap items-start gap-2 text-sm">
                @csrf
                <h2 class="{{ $heading }} w-full">Make a client</h2>
                <div>
                    <input name="rate" required placeholder="Rate per hour, e.g. 85,00" value="{{ old('rate') }}" class="rounded-md border border-zinc-700 px-3 py-1.5">
                    @error('rate')<p class="text-red-400">{{ $message }}</p>@enderror
                </div>
                <button class="rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Make a client</button>
            </form>
        @endif
    </div>

    <section class="mt-4 max-w-xl text-sm lg:sticky lg:top-4 lg:mt-0">
        <div class="{{ $card }}">
        <h2 class="{{ $heading }}">Messages</h2>
        <div class="mt-3 max-h-[28rem] overflow-y-auto lg:max-h-[60vh]">
            @forelse($prospect->messages as $message)
                @php($sent = $message->direction === 'sent')
                <div class="relative flex flex-col pb-5 pl-6 last:pb-0 {{ $loop->last ? '' : 'border-l-2 border-zinc-800' }} ml-1.5">
                    <span class="absolute -left-[7px] top-1 size-3 border-2 border-zinc-900 {{ $sent ? 'bg-indigo-500' : 'bg-teal-400' }}" aria-hidden="true"></span>
                    <div class="flex flex-wrap items-baseline gap-x-2 text-xs">
                        <span class="font-semibold uppercase tracking-wide {{ $sent ? 'text-indigo-400' : 'text-teal-300' }}">{{ $sent ? '→ Sent' : '← Received' }}</span>
                        <span class="text-zinc-300">{{ \App\Models\ProspectMessage::CHANNELS[$message->channel] ?? $message->channel }}</span>
                        <span class="text-zinc-500">{{ $message->occurred_at->format('j M Y g:i A') }}</span>
                        <label for="edit-message-{{ $message->id }}" class="ml-auto cursor-pointer text-zinc-400 underline">Edit</label>
                        <form method="POST" action="{{ route('prospects.messages.destroy', [$prospect, $message]) }}" onsubmit="return confirm('Remove this message?')">@csrf @method('DELETE')<button class="text-red-400 underline">Remove</button></form>
                    </div>
                    <div class="mt-1.5 border-l-2 pl-3 {{ $sent ? 'border-indigo-500/60' : 'border-teal-400/60' }}">
                        @if($message->subject)<p class="font-medium">{{ $message->subject }}</p>@endif
                        <p class="whitespace-pre-line break-words text-zinc-300">{{ $message->body }}</p>
                    </div>
                    <input type="checkbox" id="edit-message-{{ $message->id }}" class="peer sr-only">
                    <form method="POST" action="{{ route('prospects.messages.update', [$prospect, $message]) }}" class="mt-2 hidden w-full gap-2 rounded-md border border-zinc-700 p-3 peer-checked:grid">
                        @csrf @method('PUT')
                        <div class="grid gap-2 sm:grid-cols-3">
                            <select name="direction" aria-label="Direction" class="{{ $field }}">@foreach(\App\Models\ProspectMessage::DIRECTIONS as $key => $label)<option value="{{ $key }}" @selected($message->direction === $key)>{{ $label }}</option>@endforeach</select>
                            <select name="channel" aria-label="Channel" class="{{ $field }}">@foreach(\App\Models\ProspectMessage::CHANNELS as $key => $label)<option value="{{ $key }}" @selected($message->channel === $key)>{{ $label }}</option>@endforeach</select>
                            <input type="datetime-local" name="occurred_at" aria-label="When" value="{{ $message->occurred_at->format('Y-m-d\TH:i') }}" class="{{ $field }}">
                        </div>
                        <input name="subject" aria-label="Subject" placeholder="Subject" maxlength="200" value="{{ $message->subject }}" class="{{ $field }}">
                        <textarea name="body" aria-label="Message" rows="3" maxlength="10000" required class="{{ $field }}">{{ $message->body }}</textarea>
                        <div><button class="rounded-md bg-indigo-600 px-4 py-1.5 font-medium text-white hover:bg-indigo-700">Save message</button></div>
                    </form>
                </div>
            @empty
                <p class="text-zinc-400">No messages logged yet.</p>
            @endforelse
        </div>
        </div>
        <details class="mt-4 rounded-lg border border-zinc-800 p-4" @if($errors->has('body') || $errors->has('occurred_at')) open @endif>
        <summary class="{{ $heading }} cursor-pointer">Log a message</summary>
        <form method="POST" action="{{ route('prospects.messages.store', $prospect) }}" class="mt-3 grid gap-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-3">
                <label>Direction
                    <select name="direction" class="{{ $field }}">@foreach(\App\Models\ProspectMessage::DIRECTIONS as $key => $label)<option value="{{ $key }}" @selected(old('direction', 'sent') === $key)>{{ $label }}</option>@endforeach</select>
                </label>
                <label>Channel
                    <select name="channel" class="{{ $field }}">@foreach(\App\Models\ProspectMessage::CHANNELS as $key => $label)<option value="{{ $key }}" @selected(old('channel', 'email') === $key)>{{ $label }}</option>@endforeach</select>
                </label>
                <label>When <span class="text-zinc-400">(blank: now)</span><input type="datetime-local" name="occurred_at" value="{{ old('occurred_at') }}" class="{{ $field }}">@error('occurred_at')<span class="text-red-400">{{ $message }}</span>@enderror</label>
            </div>
            <label>Subject<input name="subject" maxlength="200" value="{{ old('subject') }}" class="{{ $field }}"></label>
            <label>Message<textarea name="body" rows="3" maxlength="10000" required class="{{ $field }}">{{ old('body') }}</textarea>@error('body')<span class="text-red-400">{{ $message }}</span>@enderror</label>
            <div><button class="rounded-md border border-zinc-700 px-4 py-1.5 hover:bg-zinc-800">Log message</button></div>
        </form>
        </details>
    </section>
    </div>
</x-layouts.app>
