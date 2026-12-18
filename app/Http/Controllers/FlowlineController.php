<?php

namespace App\Http\Controllers;

use App\Services\Flowline;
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
        ]);
    }

    /**
     * Ask Flowline for a setup link for an admin of the chosen organization, and show it once.
     */
    public function store(Request $request, Flowline $flowline): RedirectResponse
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

        return redirect()->route('flowline.index')->with('invitation', $result);
    }
}
