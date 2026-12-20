<?php

namespace App\Http\Controllers;

use App\Models\ProvisioningInvitation;
use App\Services\Flowline;
use App\Services\Vsla;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FlowlineController extends Controller
{
    public function index(Flowline $flowline): View
    {
        return view('flowline.index', [
            'configured' => $flowline->isConfigured(),
            'organizations' => $flowline->organizations(),
            'invitation' => null,
            'vslaConfigured' => app(Vsla::class)->isConfigured(),
            'vslaInvitation' => null,
            'log' => $this->log(),
        ]);
    }

    /**
     * The most recent links asked for, newest first.
     *
     * @return Collection<int, ProvisioningInvitation>
     */
    private function log(): Collection
    {
        return ProvisioningInvitation::with('user')->latest()->limit(50)->get();
    }

    /**
     * Ask the VSLA app for a sign-up link that starts a new savings group, and show it once.
     */
    public function storeVslaGroup(Request $request, Flowline $flowline, Vsla $vsla): RedirectResponse|View
    {
        $data = $request->validate([
            'vsla_email' => ['required', 'email:rfc', 'max:190'],
            'vsla_group_name' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $vsla->inviteGroup($data['vsla_email'], $data['vsla_group_name'] ?? null);

        if (isset($result['error'])) {
            return back()->withInput()->withErrors(['vsla' => $result['error']]);
        }

        $this->record($request, ProvisioningInvitation::KIND_VSLA_GROUP, $result['email'], $result['group_name'], $result['expires_at']);

        return view('flowline.index', [
            'configured' => $flowline->isConfigured(),
            'organizations' => $flowline->organizations(),
            'invitation' => null,
            'vslaConfigured' => true,
            'vslaInvitation' => $result,
            'log' => $this->log(),
        ]);
    }

    /**
     * Ask Flowline for a setup link for an admin of the chosen organization, and show it once. The page is the response itself, not a redirect, so the link cannot get lost on the way.
     */
    public function store(Request $request, Flowline $flowline): RedirectResponse|View
    {
        $data = $request->validate([
            'organization' => ['required', 'string', 'max:130'],
            'organization_name' => ['nullable', 'string', 'max:120', 'required_if:organization,new'],
            'email' => ['required', 'email:rfc', 'max:190'],
        ]);

        $existing = $data['organization'] === 'new' ? null : (int) $data['organization'];
        $result = $flowline->inviteAdmin($existing, $data['organization_name'] ?? null, $data['email']);

        if (isset($result['error'])) {
            return back()->withInput()->withErrors(['flowline' => $result['error']]);
        }

        $this->record($request, ProvisioningInvitation::KIND_FLOWLINE_ADMIN, $result['email'], $result['organization'], $result['expires_at']);

        return view('flowline.index', [
            'configured' => true,
            'organizations' => $flowline->organizations(),
            'invitation' => $result,
            'vslaConfigured' => app(Vsla::class)->isConfigured(),
            'vslaInvitation' => null,
            'log' => $this->log(),
        ]);
    }

    /** Note that a link was made. Only who it is for and when it lapses are kept, never the link. */
    private function record(Request $request, string $kind, string $email, ?string $targetName, string $expiresAt): void
    {
        ProvisioningInvitation::create([
            'user_id' => $request->user()->id,
            'kind' => $kind,
            'email' => $email,
            'target_name' => $targetName,
            'expires_at' => $expiresAt,
        ]);
    }
}
