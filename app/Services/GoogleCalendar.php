<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\GoogleConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Puts Pointy bookings in the owner's Google Calendar, each with its own Meet link.
 *
 * A failure never stops a booking or a cancellation: it is reported and the connection is flagged for the owner.
 */
class GoogleCalendar
{
    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** Where the user goes to give permission. */
    public function consentUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('pointy.google.callback'),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /** Trades the code Google sent back for a lasting token, or null when Google refuses or the permission was not given. */
    public function refreshTokenFor(string $code): ?string
    {
        try {
            $response = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => route('pointy.google.callback')]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return str_contains((string) $response->json('scope'), self::SCOPE) ? $response->json('refresh_token') : null;
    }

    public function revoke(GoogleConnection $connection): void
    {
        try {
            Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/revoke', ['token' => $connection->refresh_token])->throw();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Adds the booking to the owner's calendar and gives it the new Meet link. The guest gets nothing from Google. */
    public function addBooking(Booking $booking): void
    {
        if (! $booking->type->include_meet) {
            return;
        }

        $this->withConnection($booking, function (PendingRequest $google) use ($booking): void {
            $event = $google->post(self::EVENTS_URL.'?conferenceDataVersion=1&sendUpdates=none', [
                'summary' => "{$booking->type->name} with {$booking->guest_name}",
                'description' => trim($booking->guest_email."\n".$booking->notes),
                'start' => ['dateTime' => $booking->starts_at->toRfc3339String()],
                'end' => ['dateTime' => $booking->ends_at->toRfc3339String()],
                'conferenceData' => ['createRequest' => ['requestId' => $booking->token, 'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]],
            ])->throw();

            $booking->update(['google_event_id' => $event->json('id')]);

            // Google can still be making the room when it answers, so ask once more.
            $link = $event->json('hangoutLink') ?? $google->get(self::EVENTS_URL.'/'.$event->json('id'))->throw()->json('hangoutLink');
            if ($link === null) {
                throw new RuntimeException('Google made the event without a Meet link.');
            }

            $booking->update(['meeting_url' => $link]);
        });
    }

    public function removeBooking(Booking $booking): void
    {
        if ($booking->google_event_id === null) {
            return;
        }

        $this->withConnection($booking, function (PendingRequest $google) use ($booking): void {
            $response = $google->delete(self::EVENTS_URL.'/'.$booking->google_event_id.'?sendUpdates=none');
            // Already gone is as good as removed.
            if (! in_array($response->status(), [404, 410], true)) {
                $response->throw();
            }
        });
    }

    /**
     * @param  callable(PendingRequest): void  $callback
     */
    private function withConnection(Booking $booking, callable $callback): void
    {
        // Guests book without signing in, so the owner is named here.
        $connection = GoogleConnection::where('user_id', $booking->user_id)->first();
        if ($connection === null || ! $this->isConfigured()) {
            return;
        }

        try {
            $token = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token])->json('access_token');
            $callback(Http::withToken($token)->timeout(8));
            $connection->update(['needs_attention' => false]);
        } catch (Throwable $exception) {
            report($exception);
            $connection->update(['needs_attention' => true]);
        }
    }

    /**
     * @param  array<string, string>  $data
     */
    private function tokenRequest(array $data): Response
    {
        return Http::asForm()->timeout(8)->post(self::TOKEN_URL, $data + [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
        ])->throw();
    }
}
