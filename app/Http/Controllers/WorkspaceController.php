<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Modules;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Where an admin of the operator's workspace creates workspaces, switches their modules, hands out join codes and moves members.
 * The routes sit behind EnsureAdmin, and being an admin only counts in the operator's own workspace.
 */
class WorkspaceController extends Controller
{
    public function index(): View
    {
        return view('admin.workspaces.index', [
            'workspaces' => Workspace::withCount('users')->orderByDesc('is_operator')->orderBy('name')->get(),
            'optional' => Modules::optionalKeys(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in(Modules::optionalKeys())],
        ]);

        $workspace = Workspace::create(['name' => trim($data['name']), 'modules' => [...Modules::defaults(), ...($data['modules'] ?? [])]]);

        return redirect()->route('admin.workspaces.show', $workspace)->with('status', "{$workspace->name} was created. Share its code to let people join.");
    }

    public function show(Workspace $workspace): View
    {
        return view('admin.workspaces.show', [
            'workspace' => $workspace,
            'members' => $workspace->users()->orderBy('username')->get(),
            'otherWorkspaces' => Workspace::whereKeyNot($workspace->id)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in($workspace->toggleableModules())],
        ]);

        $workspace->update(['name' => trim($data['name'])]);
        $workspace->setToggleableModules($data['modules'] ?? []);

        return back()->with('status', "{$workspace->name} was saved.");
    }

    /** A new join code; the old one stops working. */
    public function newCode(Workspace $workspace): RedirectResponse
    {
        abort_if($workspace->is_operator, 422, 'The operator workspace has no join code.');

        $workspace->update(['join_code' => Workspace::newJoinCode()]);

        return back()->with('status', 'There is a new code. The old one no longer works.');
    }

    /** Nobody can join with a code until a new one is made. */
    public function closeJoining(Workspace $workspace): RedirectResponse
    {
        abort_if($workspace->is_operator, 422, 'The operator workspace has no join code.');

        $workspace->update(['join_code' => null]);

        return back()->with('status', 'Joining with a code is closed.');
    }

    public function destroy(Workspace $workspace): RedirectResponse
    {
        abort_if($workspace->is_operator, 422, 'The operator workspace cannot be deleted.');
        abort_if($workspace->users()->exists(), 422, 'Move or delete its members first.');

        try {
            $workspace->delete();
        } catch (QueryException) {
            return back()->withErrors(['delete' => 'This workspace still has pages, cards, files or clients, which cannot be removed with it.']);
        }

        return redirect()->route('admin.workspaces.index')->with('status', "{$workspace->name} was deleted.");
    }

    /** Puts an account in another workspace. What it made so far stays with the workspace it made it in. */
    public function moveMember(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer', 'exists:workspaces,id']]);
        abort_if($user->is($request->user()), 422, 'You cannot move your own account.');
        abort_if($user->hasRole(User::ROLE_ADMIN), 422, 'Take the admin role away before moving an account.');

        $user->forceFill(['workspace_id' => $data['workspace_id']])->save();

        return back()->with('status', "{$user->username} now belongs to {$user->workspace()->first()->name}.");
    }
}
