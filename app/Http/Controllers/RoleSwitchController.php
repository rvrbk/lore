<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Lets an account that holds several roles pick which one shapes its menu.
 */
class RoleSwitchController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(User::ROLES))]]);
        $request->user()->switchRole($data['role']);

        return redirect()->route('dashboard');
    }
}
