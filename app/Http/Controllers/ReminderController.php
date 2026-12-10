<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Reminder;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class ReminderController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->string('q')->value());
        $tag = $request->string('tag')->value();
        $filtering = $search !== '' || $tag !== '';
        $filtered = fn () => Reminder::matching($search)->withTag($tag)->with(['page', 'task', 'prospect', 'tags']);

        return view('reminders.index', [
            'search' => $search,
            'activeTag' => $tag,
            'filtering' => $filtering,
            'tags' => Tag::whereHas('reminders')->orderBy('name')->get(),
            'open' => $filtered()->open()->orderBy('due_at')->get(),
            'done' => $filtered()->whereNotNull('completed_at')->latest('completed_at')->when(! $filtering, fn ($query) => $query->limit(20))->get(),
            'tasks' => Task::where('status', '!=', 'done')->orderBy('title')->get(['id', 'title']),
            'pages' => Page::with('space')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        [$data, $tags] = Tag::liftHashtags($data, ['title', 'notes'], $data['tags'] ?? null);

        $reminder = Reminder::create(Arr::except($data, 'tags'));
        $reminder->syncTagNames($tags);

        return back();
    }

    public function update(Request $request, Reminder $reminder)
    {
        $data = $this->validated($request);
        $current = array_key_exists('tags', $data) ? $data['tags'] : $reminder->tags()->pluck('name')->all();
        [$data, $tags] = Tag::liftHashtags($data, ['title', 'notes'], $current);
        $reminder->update(Arr::except($data, 'tags') + ['notified_at' => null]);
        $reminder->syncTagNames($tags);

        return back();
    }

    public function complete(Reminder $reminder)
    {
        $reminder->complete();

        return back();
    }

    public function reopen(Reminder $reminder)
    {
        $reminder->update(['completed_at' => null]);

        return back();
    }

    public function snooze(Request $request, Reminder $reminder)
    {
        $until = match ($request->input('for')) {
            '1h' => now()->addHour(),
            'tomorrow' => now()->addDay()->setTime(9, 0),
            'week' => now()->addWeek()->setTime(9, 0),
            default => abort(422),
        };
        $reminder->snooze($until);

        return back();
    }

    public function destroy(Reminder $reminder)
    {
        $reminder->delete();

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['required', 'date'],
            'recurrence' => ['required', Rule::in(array_keys(Reminder::RECURRENCES))],
            'page_id' => ['nullable', 'exists:pages,id'],
            'task_id' => ['nullable', 'exists:tasks,id'],
            'tags' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
        $data['page_id'] = $data['page_id'] ?? null;
        $data['task_id'] = $data['task_id'] ?? null;
        $data['notes'] = $data['notes'] ?? null;

        return $data;
    }
}
