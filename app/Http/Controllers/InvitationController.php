<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Invitations are how people get into a workspace. Admins of the operator's workspace make and revoke them;
 * the routes sit behind EnsureAdmin.
 */
class InvitationController extends Controller
{
    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email', 'max:255']]);

        $invitation = Invitation::issue($workspace, $request->user(), $data['email'] ?? null);

        return back()->with('status', 'Invitation made. Copy its link below and send it to '.($invitation->email ?? 'the person you want to invite').'.');
    }

    public function destroy(Invitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 422, 'That invitation was already used.');

        $invitation->delete();

        return back()->with('status', 'Invitation revoked. Its link no longer works.');
    }
}
