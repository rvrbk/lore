<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Telegram;
use App\Support\Modules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    /** The first account sets the installation up; everyone after needs an invitation. */
    public function showRegister(Request $request): View
    {
        $firstAccount = ! User::exists();

        return view('auth.register', [
            'firstAccount' => $firstAccount,
            'invitation' => $firstAccount ? null : Invitation::openWithToken($request->query('invite')),
        ]);
    }

    public function register(Request $request, Telegram $telegram): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:40', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'invite' => ['nullable', 'string', 'max:64'],
        ]);

        if (! User::exists()) {
            // The first account runs this installation: its workspace is the operator's, with every module.
            $user = new User($data);
            $user->workspace()->associate(Workspace::create(['name' => 'Lore', 'modules' => Modules::keys(), 'is_operator' => true]));
            $user->save();
            $user->approve();
            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }

        $invitation = Invitation::openWithToken($request->input('invite'));

        if ($invitation === null) {
            throw ValidationException::withMessages(['invite' => 'This invitation is not valid anymore. Ask for a new one.']);
        }

        if (! $invitation->allowsEmail($data['email'])) {
            throw ValidationException::withMessages(['email' => 'This invitation was made for another email address.']);
        }

        $user = DB::transaction(function () use ($data, $invitation) {
            $user = new User($data);
            $user->workspace()->associate($invitation->workspace);
            $user->save();

            // Single use: if someone else accepted it a moment ago, this account is not kept.
            if (! $invitation->accept($user)) {
                throw ValidationException::withMessages(['invite' => 'This invitation is not valid anymore. Ask for a new one.']);
            }

            $user->approve();

            return $user;
        });

        $telegram->sendToAdmins('🆕 <b>New Lore account</b> joined '.e($user->workspace->name).' by invitation: '.e($user->username).' ('.e($user->email).')');

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
