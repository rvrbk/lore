@php($input = 'w-full rounded-md border border-zinc-700 px-3 py-1.5 text-sm')
<label class="text-sm">Date
    <input type="date" name="date" value="{{ old('date', $entry?->date->toDateString() ?? today()->toDateString()) }}" required class="{{ $input }}">
</label>
<label class="text-sm">Time (1:30 or 1,5)
    <input name="time" value="{{ old('time', $entry ? \App\Services\Hours\Duration::format($entry->minutes) : '') }}" required maxlength="10" class="{{ $input }}">
</label>
<label class="text-sm sm:col-span-2">Description
    <input name="description" value="{{ old('description', $entry?->description) }}" required maxlength="200" class="{{ $input }}">
</label>
<label class="text-sm">Client
    <select name="client_id" class="{{ $input }}">
        <option value="">No client (own business work)</option>
        @foreach($clients->filter(fn ($c) => $c->archived_at === null || $c->id === $entry?->client_id) as $client)
            <option value="{{ $client->id }}" @selected(old('client_id', $entry?->client_id) == $client->id)>{{ $client->name }}</option>
        @endforeach
    </select>
</label>
<label class="text-sm">Rate (€, empty for the client’s)
    <input name="rate" value="{{ old('rate', $entry?->rate === null ? '' : \App\Services\Bookkeeping\Money::format($entry->rate)) }}" inputmode="decimal" class="{{ $input }}">
</label>
<label class="flex items-center gap-1.5 text-sm sm:col-span-2">
    <input type="hidden" name="billable" value="0">
    <input type="checkbox" name="billable" value="1" @checked(old('billable', $entry ? ($entry->client_id === null || $entry->billable) : true))> Billable, if there is a client
</label>
