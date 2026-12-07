<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function show(Request $request): View
    {
        return view('company.show', ['company' => CompanyProfile::for($request->user())]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(CompanyProfile::clean($request->all()));
        $data = $request->validate(CompanyProfile::rules(), attributes: array_merge(...array_values(CompanyProfile::SECTIONS)));

        CompanyProfile::for($request->user())->fill($data)->save();

        return redirect()->route('company.show');
    }
}
