<?php

namespace App\Http\Controllers;

use App\Models\GoogleConnection;
use App\Services\GoogleCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Connects and disconnects the signed-in user's Google Calendar for Pointy.
 */
class PointyGoogleController extends Controller
{
    private const STATE = 'google-oauth-state';

    public function connect(Request $request, GoogleCalendar $google): RedirectResponse
    {
        abort_unless($google->isConfigured(), 404);

        $state = Str::random(40);
        $request->session()->put(self::STATE, $state);

        return redirect()->away($google->consentUrl($state));
    }

    public function callback(Request $request, GoogleCalendar $google): RedirectResponse
    {
        $expected = $request->session()->pull(self::STATE);
        $code = $request->query('code');
        $valid = is_string($expected) && hash_equals($expected, (string) $request->query('state')) && is_string($code);

        $token = $valid ? $google->refreshTokenFor($code) : null;
        if ($token === null) {
            return redirect()->route('pointy.index')->withErrors(['google' => 'Google Calendar was not connected. Try again and allow access to your calendar events.']);
        }

        GoogleConnection::updateOrCreate(['user_id' => $request->user()->id], ['refresh_token' => $token, 'needs_attention' => false]);

        return redirect()->route('pointy.index');
    }

    public function disconnect(Request $request, GoogleCalendar $google): RedirectResponse
    {
        $connection = GoogleConnection::where('user_id', $request->user()->id)->first();
        if ($connection !== null) {
            $google->revoke($connection);
            $connection->delete();
        }

        return redirect()->route('pointy.index');
    }
}
