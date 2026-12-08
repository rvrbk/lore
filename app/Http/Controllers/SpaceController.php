<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Scopes\VisiblePageScope;
use App\Models\Space;
use Illuminate\Http\Request;

class SpaceController extends Controller
{
    public function create()
    {
        return view('spaces.form', ['space' => new Space]);
    }

    public function store(Request $request)
    {
        $space = Space::create($this->validated($request));

        return redirect()->route('spaces.show', $space);
    }

    public function show(Space $space)
    {
        return view('spaces.show', ['space' => $space->load('creator'), 'tree' => $space->tree()]);
    }

    public function edit(Space $space)
    {
        return view('spaces.form', ['space' => $space]);
    }

    public function update(Request $request, Space $space)
    {
        $data = $this->validated($request);

        if (! $space->canChangePrivacy($request->user())) {
            unset($data['is_private']);
        }
        if (($data['is_private'] ?? false) && ! $space->is_private && $space->hasPagesByOthers($request->user())) {
            return back()->withInput()->withErrors(['is_private' => 'This space holds pages made by another user, so it cannot be made private.']);
        }
        $space->update($data);

        return redirect()->route('spaces.show', $space);
    }

    public function destroy(Request $request, Space $space)
    {
        $hasHiddenPages = Page::withoutGlobalScope(VisiblePageScope::class)
            ->whereBelongsTo($space)
            ->where('is_private', true)
            ->where('created_by', '!=', $request->user()->id)
            ->exists();

        if ($hasHiddenPages) {
            return back()->withErrors(['space' => 'This space holds private pages of another user, so it cannot be deleted.']);
        }

        $space->delete();

        return redirect()->route('dashboard');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_private' => ['sometimes', 'boolean'],
        ]);
    }
}
