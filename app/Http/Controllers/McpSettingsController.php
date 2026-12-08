<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\McpClients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/**
 * Where a user manages what may read and write their Lore over MCP: bearer tokens they make themselves (such as for
 * Claude Code), and apps they let in by signing in through the browser (such as claude.ai).
 */
class McpSettingsController extends Controller
{
    public function show(Request $request): View
    {
        $endpoint = route('mcp.lore');

        return view('settings.mcp', [
            'endpoint' => $endpoint,
            'clients' => McpClients::snippets('lore', $endpoint, session('new_token') ?? '<your token>'),
            'tokens' => $request->user()->tokens()->latest('id')->get(),
            'apps' => $this->connectedApps($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:60']])['name'];

        return redirect()->route('settings.mcp')->with('new_token', $request->user()->createToken($name)->plainTextToken);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->firstOrFail()->delete();

        return redirect()->route('settings.mcp')->with('status', 'Token revoked. Clients using it can no longer connect.');
    }

    /** Takes away everything an app holds for this user, so it has to ask to be let in again. */
    public function disconnect(Request $request, string $client): RedirectResponse
    {
        $tokens = Passport::token()->newQuery()->where('user_id', $request->user()->getKey())->where('client_id', $client)->get();
        abort_if($tokens->isEmpty(), 404);

        $tokens->each(function (Token $token): void {
            $token->refreshToken?->revoke();
            $token->revoke();
        });
        Passport::authCode()->newQuery()->where('user_id', $request->user()->getKey())->where('client_id', $client)->update(['revoked' => true]);

        return redirect()->route('settings.mcp')->with('status', 'App disconnected. It can no longer reach your Lore.');
    }

    /**
     * The apps that can still get in: they hold a live access token, or a refresh token to get a new one.
     *
     * @return Collection<int, Token>
     */
    private function connectedApps(User $user): Collection
    {
        return Passport::token()->newQuery()
            ->with('client')
            ->where('user_id', $user->getKey())
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $query) => $query->where('revoked', false)->where('expires_at', '>', now())))
            ->latest('created_at')
            ->get()
            ->unique('client_id')
            ->values();
    }
}
