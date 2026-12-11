<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Telegram;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Where an admin approves or rejects the accounts that registered.
 */
class PendingUserController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('admin.users', [
            'pendingUsers' => User::with('workspace')->pending()->oldest()->get(),
            'approvedUsers' => User::with('workspace')->whereNotNull('approved_at')->orderBy('username')->get(),
        ]);
    }

    public function approve(Request $request, User $user, Telegram $telegram): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $user->approve();
        $telegram->sendTo($user, '✅ <b>Lore</b>: your account was approved. You can log in now.');

        return back()->with('status', "{$user->username} is approved.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_if($user->isApproved(), 422, 'Only accounts waiting for approval can be rejected.');

        $user->delete();

        return back()->with('status', "{$user->username} was rejected and removed.");
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($user->isApproved(), 422, 'Approve the account before giving it a role.');

        $data = $request->validate(['roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(array_keys(User::ROLES))]]);
        $roles = $user->is($request->user()) ? [User::ROLE_ADMIN, ...$data['roles']] : $data['roles'];
        abort_if(in_array(User::ROLE_ADMIN, $roles, true) && ! $user->workspace?->is_operator, 422, 'Only members of the operator workspace can be admins. Move the account there first.');
        $user->assignRoles($roles);

        return back()->with('status', "{$user->username} now holds: ".collect($user->roles())->map(fn (string $role) => User::ROLES[$role])->implode(', ').'.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($user->isApproved(), 422, 'Reject accounts that wait for approval instead.');
        abort_if($user->is($request->user()), 422, 'You cannot delete your own account.');
        abort_if($user->isAdmin(), 422, 'Take the admin role away before deleting an account.');

        try {
            $user->delete();
        } catch (QueryException) {
            return back()->withErrors(['delete' => "{$user->username} still has bookkeeping or invoices, which cannot be removed with the account."]);
        }

        return back()->with('status', "{$user->username} and everything they owned was deleted.");
    }
}
