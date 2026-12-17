<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\ProspectProfile;
use App\Models\ProspectSearchPreset;
use App\Models\ProspectSearchRun;
use App\Services\Bookkeeping\Money;
use App\Services\Prospects\ProspectAi;
use App\Services\Prospects\ProspectConverter;
use App\Services\Prospects\ProspectSearch;
use App\Services\Prospects\ProspectSearchFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Potential clients for verbeek.ug and the profile the AI search works from. */
class ProspectController extends Controller
{
    public function index(Request $request): View
    {
        return view('prospects.index', [
            'columns' => Prospect::query()->orderByDesc('fit_score')->latest()->get()->groupBy('status'),
            'profile' => ProspectProfile::firstOrNew(),
            'presets' => ProspectSearchPreset::with('lastRun')->orderBy('name')->get(),
        ]);
    }

    public function searches(): View
    {
        return view('prospects.searches', ['runs' => ProspectSearchRun::query()->latest('started_at')->limit(30)->get()]);
    }

    public function show(Prospect $prospect): View
    {
        return view('prospects.show', [
            'prospect' => $prospect->load('contact'),
            'contacts' => auth()->user()->hasModule('contacts') ? Contact::whereDoesntHave('prospect')->orderBy('name')->get() : collect(),
        ]);
    }

    /** Adds a company found by hand; a website that is already a prospect is refused so nobody is chased twice. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'city' => ['nullable', 'string', 'max:200'],
            'industry' => ['nullable', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:200'],
            'contact_role' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:200'],
            'contact_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'company_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'summary' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $domain = Prospect::domainOf($data['website'] ?? null);
        if ($domain !== null && Prospect::where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['website' => 'A prospect with the website '.$domain.' already exists.']);
        }

        $prospect = Prospect::create($data + ['source' => 'manual']);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Prospect added.');
    }

    public function profile(Request $request): RedirectResponse
    {
        ProspectProfile::firstOrNew()->fill($request->validate([
            'ideal_client' => ['nullable', 'string', 'max:3000'],
            'exclusions' => ['nullable', 'string', 'max:2000'],
            'services' => ['nullable', 'string', 'max:3000'],
        ]))->save();

        return redirect()->route('prospects.index')->with('status', 'Profile saved.');
    }

    public function search(Request $request, ProspectSearch $search): RedirectResponse
    {
        $data = $request->validate(['focus' => ['nullable', 'string', 'max:300'], 'preset_id' => ['nullable', 'integer']]);

        if (ProspectProfile::first()?->isComplete() !== true) {
            return redirect()->route('prospects.index')->withErrors(['search' => 'Describe the ideal client first.']);
        }

        $preset = filled($data['preset_id'] ?? null) ? ProspectSearchPreset::findOrFail($data['preset_id']) : null;

        $search->startFor($request->user(), $data['focus'] ?? null, $preset);

        return redirect()->route('prospects.index')->with('status', 'Searching. This takes a minute or two; reload the page to see new prospects.');
    }

    public function storePreset(Request $request): RedirectResponse
    {
        ProspectSearchPreset::create($request->validate(['name' => ['required', 'string', 'max:60'], 'focus' => ['required', 'string', 'max:300']]));

        return redirect()->route('prospects.index')->with('status', 'Preset saved.');
    }

    /** Replaces the generated presets with new ones made from the current ideal client; hand-made ones stay. */
    public function generatePresets(ProspectAi $ai): RedirectResponse
    {
        $profile = ProspectProfile::first();
        if ($profile?->isComplete() !== true) {
            return redirect()->route('prospects.index')->withErrors(['search' => 'Describe the ideal client first.']);
        }

        set_time_limit(120);

        try {
            $suggested = $ai->suggestPresets($profile);
        } catch (ProspectSearchFailed $exception) {
            return redirect()->route('prospects.index')->withErrors(['search' => $exception->getMessage()]);
        }

        if ($suggested === []) {
            return redirect()->route('prospects.index')->withErrors(['search' => 'No presets came back. Try again.']);
        }

        ProspectSearchPreset::where('generated', true)->delete();
        foreach ($suggested as $preset) {
            ProspectSearchPreset::create($preset + ['generated' => true]);
        }

        return redirect()->route('prospects.index')->with('status', count($suggested).' presets made from the profile.');
    }

    public function destroyPreset(ProspectSearchPreset $preset): RedirectResponse
    {
        $preset->delete();

        return redirect()->route('prospects.index')->with('status', 'Preset removed.');
    }

    public function update(Request $request, Prospect $prospect): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_diff(array_keys(Prospect::STATUSES), ['won']))],
            'contact_name' => ['nullable', 'string', 'max:200'],
            'contact_role' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:200'],
            'contact_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'company_linkedin' => ['nullable', 'string', 'max:255', Prospect::LINKEDIN_RULE],
            'notes' => ['nullable', 'string', 'max:5000'],
            'outreach_subject' => ['nullable', 'string', 'max:200'],
            'outreach_draft' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($data['status'] === 'contacted' && $prospect->status !== 'contacted') {
            $data['last_contacted_at'] = now();
        }

        $prospect->update($data);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Saved.');
    }

    /** Drag-and-drop target on the board. Won is reached only by converting to a client, so it is neither a source nor a target. */
    public function move(Request $request, Prospect $prospect): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_diff(array_keys(Prospect::STATUSES), ['won']))]]);

        abort_if($prospect->status === 'won', 422, 'A won prospect is already a client.');

        if ($data['status'] === 'contacted' && $prospect->status !== 'contacted') {
            $prospect->last_contacted_at = now();
        }

        $prospect->status = $data['status'];
        $prospect->save();

        return response()->json(['status' => $prospect->status]);
    }

    public function storeMessage(Request $request, Prospect $prospect): RedirectResponse
    {
        $data = $request->validate(ProspectMessage::rules());

        $data['occurred_at'] ??= now();

        $prospect->messages()->create($data);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Message logged.');
    }

    public function updateMessage(Request $request, Prospect $prospect, ProspectMessage $message): RedirectResponse
    {
        abort_unless($message->prospect_id === $prospect->id, 404);

        $data = $request->validate(ProspectMessage::rules());
        $data['occurred_at'] ??= $message->occurred_at;

        $message->update($data);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Message saved.');
    }

    public function destroyMessage(Prospect $prospect, ProspectMessage $message): RedirectResponse
    {
        abort_unless($message->prospect_id === $prospect->id, 404);

        $message->delete();

        return redirect()->route('prospects.show', $prospect)->with('status', 'Message removed.');
    }

    public function draft(Prospect $prospect, ProspectAi $ai): RedirectResponse
    {
        try {
            $draft = $ai->draftOutreach($prospect, ProspectProfile::firstOrNew());
            $prospect->update(['outreach_subject' => $draft['subject'], 'outreach_draft' => $draft['body']]);
        } catch (ProspectSearchFailed $exception) {
            return redirect()->route('prospects.show', $prospect)->withErrors(['draft' => $exception->getMessage()]);
        }

        return redirect()->route('prospects.show', $prospect)->with('status', 'New draft written.');
    }

    public function convert(Request $request, Prospect $prospect, ProspectConverter $converter): RedirectResponse
    {
        $rate = $request->validate(['rate' => ['required', 'string']])['rate'];

        try {
            $cents = Money::parse($rate);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['rate' => $exception->getMessage()]);
        }

        $converter->convert($prospect, $cents);

        return redirect()->route('prospects.show', $prospect)->with('status', 'Now a client.');
    }

    public function destroy(Prospect $prospect): RedirectResponse
    {
        $prospect->delete();

        return redirect()->route('prospects.index');
    }
}
