<?php

namespace App\Http\Controllers;

use App\Services\Flowline;
use App\Services\Vsla;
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
        ]);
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

        return view('flowline.index', [
            'configured' => $flowline->isConfigured(),
            'organizations' => $flowline->organizations(),
            'invitation' => null,
            'vslaConfigured' => true,
            'vslaInvitation' => $result,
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

        return view('flowline.index', [
            'configured' => true,
            'organizations' => $flowline->organizations(),
            'invitation' => $result,
            'vslaConfigured' => app(Vsla::class)->isConfigured(),
            'vslaInvitation' => null,
        ]);
    }
}
