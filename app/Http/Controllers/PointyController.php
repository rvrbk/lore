<?php

namespace App\Http\Controllers;

use App\Mail\BookingRequestMail;
use App\Models\AvailabilityException;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\GoogleConnection;
use App\Models\PointySite;
use App\Services\BookingFunnel;
use App\Services\BookingNotifier;
use App\Services\GoogleAnalytics;
use App\Services\GoogleCalendar;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PointyController extends Controller
{
    public function index(BookingFunnel $funnel, GoogleAnalytics $analytics)
    {
        $sites = PointySite::orderBy('name')->get();

        return view('pointy.index', [
            'funnel' => $funnel->for($sites, $analytics->summary()),
            'types' => BookingType::with(['exceptions' => fn ($query) => $query->whereRaw('coalesce(end_date, date) >= ?', [now()->toDateString()])->orderBy('date')])->withCount(['bookings' => fn ($query) => $query->active()->where('starts_at', '>=', now())])->orderBy('name')->get(),
            'bookings' => Booking::active()->where('ends_at', '>=', now())->with('type')->orderBy('starts_at')->get(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'sites' => $sites,
            'googleConfigured' => app(GoogleCalendar::class)->isConfigured(),
            'google' => GoogleConnection::where('user_id', auth()->id())->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['name']);
        BookingType::create($data);

        return redirect()->route('pointy.index');
    }

    public function update(Request $request, BookingType $bookingType): RedirectResponse
    {
        $data = $this->validated($request, $bookingType);
        $data['slug'] = $data['slug'] ?? $bookingType->slug;
        $bookingType->update($data);

        return redirect()->route('pointy.index');
    }

    public function destroy(BookingType $bookingType): RedirectResponse
    {
        $bookingType->delete();

        return redirect()->route('pointy.index');
    }

    public function storeSite(Request $request): RedirectResponse
    {
        PointySite::create($this->validatedSite($request));

        return redirect()->route('pointy.index');
    }

    public function updateSite(Request $request, PointySite $site): RedirectResponse
    {
        $site->update($this->validatedSite($request, $site));

        return redirect()->route('pointy.index');
    }

    public function destroySite(PointySite $site): RedirectResponse
    {
        $site->delete();

        return redirect()->route('pointy.index');
    }

    public function storeException(Request $request, BookingType $bookingType): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:start_time', 'date_format:H:i', 'after:start_time'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $bookingType->exceptions()->updateOrCreate(['date' => $data['date']], [
            'end_date' => ($data['end_date'] ?? null) !== $data['date'] ? ($data['end_date'] ?? null) : null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('pointy.index');
    }

    public function destroyException(AvailabilityException $exception): RedirectResponse
    {
        $exception->delete();

        return redirect()->route('pointy.index');
    }

    public function sendRequest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'booking_type_id' => ['required', Rule::exists('booking_types', 'id')->where('is_active', true)],
            'guest_email' => ['required', 'email', 'max:200'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $type = BookingType::findOrFail($data['booking_type_id']);
        Mail::to($data['guest_email'])->send(new BookingRequestMail($type, $data['guest_name'] ?? null, $data['note'] ?? null));

        return back()->with('status', "Booking request for {$type->name} sent to {$data['guest_email']}.");
    }

    public function cancel(Booking $booking, BookingNotifier $notifier): RedirectResponse
    {
        if (! $booking->isCancelled()) {
            $booking->cancel();
            $notifier->send($booking, 'cancelled');
        }

        return redirect()->route('pointy.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BookingType $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:60', Rule::unique('booking_types', 'slug')->ignore($ignore)],
            'description' => ['nullable', 'string', 'max:1000'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'weekday_hours' => ['nullable', 'array'],
            'weekday_hours.*.start_time' => ['nullable', 'required_with:weekday_hours.*.end_time', 'date_format:H:i'],
            'weekday_hours.*.end_time' => ['nullable', 'required_with:weekday_hours.*.start_time', 'date_format:H:i', 'after:weekday_hours.*.start_time'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'min_notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'max_days_ahead' => ['required', 'integer', 'min:1', 'max:365'],
            'meet_url' => ['nullable', 'url:https', 'max:255', 'regex:#^https://meet\.google\.com/[a-z0-9-]+(\?.*)?$#i'],
        ], ['slug.regex' => 'Use lowercase letters, numbers and dashes for the link.', 'meet_url.regex' => 'Use a Google Meet link, like https://meet.google.com/abc-defg-hij.']);

        $data['days'] = array_map('intval', $data['days']);
        $data['weekday_hours'] = collect($data['weekday_hours'] ?? [])
            ->filter(fn (array $hours, int|string $weekday) => in_array((int) $weekday, $data['days'], true) && filled($hours['start_time'] ?? null) && filled($hours['end_time'] ?? null))
            ->map(fn (array $hours) => ['start_time' => $hours['start_time'], 'end_time' => $hours['end_time']])
            ->all() ?: null;
        $data['is_active'] = $request->boolean('is_active');
        $data['include_meet'] = $request->boolean('include_meet');
        if ($data['include_meet'] && blank($data['meet_url'] ?? null) && blank(config('services.pointy.meet_url')) && ! GoogleConnection::where('user_id', $ignore->user_id ?? $request->user()->id)->exists()) {
            throw ValidationException::withMessages(['meet_url' => 'Add your Google Meet link, or switch the Meet link off.']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSite(Request $request, ?PointySite $ignore = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'key' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:60', Rule::unique('pointy_sites', 'key')->ignore($ignore)],
            'css' => ['nullable', 'string', 'max:20000'],
        ], ['key.regex' => 'Use lowercase letters, numbers and dashes for the site key.']);
    }

    private function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'meeting';
        $slug = $base;
        for ($suffix = 2; BookingType::where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
