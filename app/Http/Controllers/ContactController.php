<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\Prospect;
use App\Models\Tag;
use App\Models\Upload;
use App\Services\Bookkeeping\Money;
use App\Services\Contacts\ContactRoles;
use App\Services\Library;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** The people in the business network: partners, consultants, suppliers. */
class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(Contact::TYPES))],
            'tag' => ['nullable', 'string', 'max:50'],
            'role' => ['nullable', Rule::in(['client', 'prospect', 'none'])],
            'due' => ['nullable', 'boolean'],
            'archived' => ['nullable', 'boolean'],
        ]);

        $contacts = Contact::query()
            ->with(['client', 'prospect', 'tags'])
            ->matching($filters['q'] ?? null)
            ->withTag($filters['tag'] ?? null)
            ->withRole($filters['role'] ?? null)
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when($filters['due'] ?? false, fn ($query) => $query->followUpDue())
            ->when($filters['archived'] ?? false, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->orderBy('name')
            ->get();

        return view('contacts.index', [
            'contacts' => $contacts,
            'filters' => $filters,
            'tags' => Tag::whereHas('contacts')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->input($request);
        $this->refuseDuplicateEmail($data['email'] ?? null);

        $contact = Contact::create(collect($data)->except('tags')->all() + ['user_id' => $request->user()->id]);
        $contact->syncTagNames($data['tags'] ?? null);

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact added.');
    }

    public function show(Contact $contact): View
    {
        $contact->load(['client', 'prospect', 'tags', 'interactions', 'uploads']);

        return view('contacts.show', [
            'contact' => $contact,
            'clients' => Client::whereNull('contact_id')->orderBy('name')->get(),
            'prospects' => Prospect::whereNull('contact_id')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $data = $this->input($request);
        $this->refuseDuplicateEmail($data['email'] ?? null, $contact);

        $contact->update(collect($data)->except('tags')->all() + ['archived_at' => $request->boolean('archived') ? ($contact->archived_at ?? now()) : null]);
        $contact->syncTagNames($data['tags'] ?? null);

        return redirect()->route('contacts.show', $contact)->with('status', 'Saved.');
    }

    /** Unlinks the client and prospect, which stay as they are, and removes the contact with its interactions and follow-up. */
    public function destroy(Contact $contact): RedirectResponse
    {
        $contact->delete();
        $contact->syncTagNames(null);

        return redirect()->route('contacts.index')->with('status', 'Contact deleted.');
    }

    public function storeInteraction(Request $request, Contact $contact): RedirectResponse
    {
        $data = $request->validate(ContactInteraction::rules());
        $data['happened_on'] ??= today();

        $contact->interactions()->create($data);

        return redirect()->route('contacts.show', $contact)->with('status', 'Interaction logged.');
    }

    public function destroyInteraction(Contact $contact, ContactInteraction $interaction): RedirectResponse
    {
        abort_unless($interaction->contact_id === $contact->id, 404);

        $interaction->delete();

        return redirect()->route('contacts.show', $contact)->with('status', 'Interaction removed.');
    }

    /** Files a document under the contact. It is not an asset: the Assets section does not list it. */
    public function storeFile(Request $request, Contact $contact, Library $library): RedirectResponse
    {
        $data = $request->validate(['file' => Library::fileRules(), 'title' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:2000']]);

        $library->store($request->user(), $request->file('file'), $data + ['contact_id' => $contact->id]);

        return redirect()->route('contacts.show', $contact)->with('status', 'File added.');
    }

    public function destroyFile(Contact $contact, Upload $upload, Library $library): RedirectResponse
    {
        abort_unless($upload->contact_id === $contact->id, 404);

        $library->delete($upload);

        return redirect()->route('contacts.show', $contact)->with('status', 'File removed.');
    }

    public function makeProspect(Request $request, Contact $contact, ContactRoles $roles): RedirectResponse
    {
        $prospect = $roles->makeProspect($contact, $request->user());

        return redirect()->route('prospects.show', $prospect)->with('status', 'Prospect made from this contact.');
    }

    public function makeClient(Request $request, Contact $contact, ContactRoles $roles): RedirectResponse
    {
        $data = $request->validate(['rate' => ['required', 'string', 'max:30']]);

        try {
            $rate = Money::parse($data['rate']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['rate' => $exception->getMessage()]);
        }

        $roles->makeClient($contact, $request->user(), $rate);

        return redirect()->route('contacts.show', $contact)->with('status', 'Client made from this contact.');
    }

    /** Links an existing client or prospect to this contact. */
    public function link(Request $request, Contact $contact, ContactRoles $roles): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(['client', 'prospect'])], 'record_id' => ['required', 'integer']]);

        $record = $data['role'] === 'client' ? Client::findOrFail($data['record_id']) : Prospect::findOrFail($data['record_id']);
        $roles->link($record, $contact);

        return redirect()->route('contacts.show', $contact)->with('status', 'Linked.');
    }

    /** Sets or clears the contact of a client or a prospect, from the client's or prospect's own page. */
    public function linkProspect(Request $request, Prospect $prospect, ContactRoles $roles): RedirectResponse
    {
        $data = $request->validate(['contact_id' => ['nullable', 'integer']]);
        $roles->link($prospect, filled($data['contact_id'] ?? null) ? Contact::findOrFail($data['contact_id']) : null);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Contact saved.');
    }

    public function linkClient(Request $request, Client $client, ContactRoles $roles): RedirectResponse
    {
        $data = $request->validate(['contact_id' => ['nullable', 'integer']]);
        $roles->link($client, filled($data['contact_id'] ?? null) ? Contact::findOrFail($data['contact_id']) : null);

        return redirect()->route('clients.index')->with('status', 'Contact saved.');
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate(Contact::rules() + ['tags' => ['nullable', 'string', 'max:300']]);
    }

    /** One person is one contact: an email already in the workspace is refused. */
    private function refuseDuplicateEmail(?string $email, ?Contact $except = null): void
    {
        if (Contact::emailTaken($email, $except)) {
            throw ValidationException::withMessages(['email' => 'A contact with this email already exists.']);
        }
    }
}
