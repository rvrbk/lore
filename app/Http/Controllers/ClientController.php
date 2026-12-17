<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Services\Bookkeeping\Money;
use App\Services\Hours\HoursLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class ClientController extends Controller
{
    public function __construct(private HoursLog $hours) {}

    public function index(): View
    {
        return view('clients.index', [
            'clients' => Client::with(['user', 'contact'])->orderBy('archived_at')->orderBy('name')->get(),
            'contacts' => auth()->user()->hasModule('contacts') ? Contact::whereDoesntHave('client')->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->hours->addClient($request->user(), $this->input($request));

        return redirect()->route('clients.index');
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $this->hours->updateClient($client, $this->input($request) + ['archived' => $request->boolean('archived')]);

        return redirect()->route('clients.index');
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'rate' => ['required', 'string', 'max:30'],
            'country' => ['nullable', 'string', 'max:2'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'street' => ['nullable', 'string', 'max:200'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:200'],
        ]);

        try {
            $data['rate'] = Money::parse($data['rate']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['rate' => $exception->getMessage()]);
        }

        return $data;
    }
}
