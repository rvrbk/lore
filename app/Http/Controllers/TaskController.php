<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Reminder;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $tag = $request->query('tag');

        return view('tasks.index', [
            'columns' => Task::onBoard()->with(['tags', 'page', 'reminder', 'creator'])->withTag($tag)->orderBy('position')->orderBy('id')->get()->groupBy('status'),
            'activeTag' => $tag,
            'tags' => Tag::whereHas('tasks', fn ($query) => $query->onBoard())->orderBy('name')->get(),
            'pages' => Page::with('space')->orderBy('title')->get(),
        ]);
    }

    public function archive(): View
    {
        return view('tasks.archive', [
            'tasks' => Task::whereNotNull('archived_at')->with(['tags', 'page'])->orderByDesc('completed_at')->orderByDesc('id')->get(),
        ]);
    }

    public function restore(Task $task): RedirectResponse
    {
        $task->moveTo('todo', PHP_INT_MAX);

        return redirect()->route('tasks.archive');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        [$data, $tags] = Tag::liftHashtags($validated, ['title', 'description'], $validated['tags'] ?? null);
        $task = Task::createAtBottom(Arr::except($data, ['tags', 'remind_at']));
        $task->syncTagNames($tags);

        return redirect()->back(fallback: route('tasks.index'));
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $validated = $this->validated($request);
        $current = array_key_exists('tags', $validated) ? $validated['tags'] : $task->tags()->pluck('name')->all();
        [$data, $tags] = Tag::liftHashtags($validated, ['title', 'description'], $current);
        $status = $data['status'] ?? $task->status;
        unset($data['status']);

        $remindAt = Arr::pull($data, 'remind_at');
        // A linked page the user cannot see is not among the choices, so an empty choice keeps the link.
        if ($data['page_id'] === null && $task->page_id !== null && $task->page === null) {
            unset($data['page_id']);
        }
        $task->update(Arr::except($data, 'tags'));
        if ($request->has('remind_at')) {
            $task->syncReminder($remindAt);
        }
        $task->syncTagNames($tags);

        if ($status !== $task->status) {
            $task->moveTo($status, PHP_INT_MAX);
        }

        return redirect()->route('tasks.index');
    }

    public function destroy(Task $task): RedirectResponse
    {
        $task->delete();

        return redirect()->route('tasks.index');
    }

    /**
     * Drag-and-drop target: place the task in a column at a zero-based index.
     */
    public function move(Request $request, Task $task): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
            'position' => ['required', 'integer', 'min:0'],
        ]);

        $task->moveTo($data['status'], $data['position']);

        return response()->json(['status' => $task->status]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(array_keys(Task::STATUSES))],
            'priority' => ['sometimes', Rule::in(array_keys(Task::PRIORITIES))],
            'due_on' => ['nullable', 'date'],
            'page_id' => ['nullable', 'exists:pages,id'],
            'recurrence' => ['sometimes', Rule::in(array_keys(Reminder::RECURRENCES))],
            'tags' => ['nullable', 'string', 'max:300'],
            'remind_at' => ['nullable', 'date'],
            'checklist' => ['nullable', 'array', 'max:50'],
            'checklist.*.text' => ['nullable', 'string', 'max:200'],
            'checklist.*.done' => ['nullable', 'boolean'],
        ]);
        $data['due_on'] = $data['due_on'] ?? null;
        $data['page_id'] = $data['page_id'] ?? null;
        $data['checklist'] = collect($data['checklist'] ?? [])
            ->map(fn (array $item) => ['text' => trim((string) ($item['text'] ?? '')), 'done' => (bool) ($item['done'] ?? false)])
            ->filter(fn (array $item) => $item['text'] !== '')
            ->values()->all() ?: null;

        return $data;
    }
}
