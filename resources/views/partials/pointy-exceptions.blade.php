@php
    $field = 'rounded-md border border-zinc-700 px-3 py-1.5 text-sm';
    $addFormId = 'exception-add-'.$type->id;
@endphp
<div class="border border-zinc-800 p-3">
    <h4 class="text-xs font-semibold text-zinc-300">Days off and special days</h4>
    <p class="mt-1 text-xs text-zinc-500">These override the weekly hours above. Fill in one date to close that day, or add an end date to close a whole period, like a vacation. Fill in hours to be open then instead (also on a day that is normally off). Times are in {{ str_replace('_', ' ', $type->timezone) }}.</p>
    @foreach($type->exceptions as $exception)
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
            <span class="text-zinc-200">
                {{ $exception->date->format('D j M Y') }}@if($exception->isPeriod()) – {{ $exception->end_date->format('D j M Y') }}@endif
                · {{ $exception->isClosed() ? ($exception->isPeriod() ? 'not available' : 'closed') : $exception->start_time.'–'.$exception->end_time }}@if($exception->note) <span class="text-zinc-500">· {{ $exception->note }}</span>@endif
            </span>
            <button form="exception-remove-{{ $exception->id }}" class="text-xs text-red-400 hover:underline">Remove</button>
        </div>
    @endforeach
    <div class="mt-3 flex flex-wrap items-end gap-2">
        <label class="text-xs text-zinc-400">From date<input form="{{ $addFormId }}" type="date" name="date" required class="{{ $field }} mt-1 block"></label>
        <label class="text-xs text-zinc-400">Until date (optional)<input form="{{ $addFormId }}" type="date" name="end_date" class="{{ $field }} mt-1 block"></label>
        <label class="text-xs text-zinc-400">Open from (optional)<input form="{{ $addFormId }}" type="time" name="start_time" class="{{ $field }} mt-1 block"></label>
        <label class="text-xs text-zinc-400">Open until<input form="{{ $addFormId }}" type="time" name="end_time" class="{{ $field }} mt-1 block"></label>
        <label class="text-xs text-zinc-400">Note<input form="{{ $addFormId }}" name="note" maxlength="255" placeholder="e.g. Vacation" class="{{ $field }} mt-1 block"></label>
        <button form="{{ $addFormId }}" class="rounded-md bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Add</button>
    </div>
</div>
