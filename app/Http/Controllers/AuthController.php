<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Telegram;
use App\Support\Modules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (! User::exists()) {
            return redirect()->route('register');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if ($user === null || ! $provider->validateCredentials($user, $credentials)) {
            throw ValidationException::withMessages(['username' => 'Wrong username or password.']);
        }

        if (! $user->isApproved()) {
            throw ValidationException::withMessages(['username' => 'Your account is waiting for approval.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put([
                TwoFactorChallengeController::PENDING_USER => $user->id,
                TwoFactorChallengeController::PENDING_REMEMBER => $request->boolean('remember'),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function showRegister(Request $request): View
    {
        return view('auth.register', ['firstAccount' => ! User::exists(), 'code' => (string) $request->query('code')]);
    }

    public function register(Request $request, Telegram $telegram): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:40', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'workspace_choice' => ['nullable', 'in:create,join'],
            'workspace_name' => ['nullable', 'string', 'max:100'],
            'workspace_code' => ['nullable', 'string', 'max:40'],
        ]);

        $isFirstAccount = ! User::exists();
        $user = new User($data);
        if ($isFirstAccount) {
            // The first account runs this installation: its workspace is the operator's, with every module.
            $user->workspace()->associate(Workspace::create(['name' => 'Lore', 'modules' => Modules::keys(), 'is_operator' => true]));
        } else {
            $user->workspace()->associate($this->chosenWorkspace($request));
        }
        $user->save();

        if ($isFirstAccount) {
            $user->approve();
            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }

        $telegram->sendToAdmins('🆕 <b>New Lore account</b> waiting for approval: '.e($user->username).' ('.e($user->email).') in workspace '.e($user->workspace->name)."\n".route('admin.users.index'));

        return redirect()->route('login')->with('status', 'Thanks! Your account is created. You can log in once an admin has approved it.');
    }

    /**
     * The workspace the new account asked for: the one its code belongs to, or a new one of its own named as they wish.
     * A code that belongs to no workspace is refused without saying whether it ever existed.
     */
    private function chosenWorkspace(Request $request): Workspace
    {
        if ($request->input('workspace_choice') === 'join') {
            $workspace = Workspace::joinableWith($request->input('workspace_code'));

            if ($workspace === null) {
                throw ValidationException::withMessages(['workspace_code' => 'That code does not belong to a workspace. Ask the person who invited you for it.']);
            }

            return $workspace;
        }

        return Workspace::create([
            'name' => trim((string) $request->input('workspace_name')) ?: $request->input('username')."'s workspace",
            'modules' => Modules::defaults(),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
