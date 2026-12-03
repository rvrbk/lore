<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingType;
use App\Models\CalendarSource;
use App\Models\GoogleConnection;
use App\Models\User;
use App\Services\CalendarAgenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PointyGoogleCalendarTest extends TestCase
{
    use RefreshDatabase;

    private const FIXED = 'https://meet.google.com/fix-edli-nk';

    private const FRESH = 'https://meet.google.com/new-link-abc';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-23 06:00:00');
        config(['services.google.client_id' => 'client-id', 'services.google.client_secret' => 'client-secret']);
        Mail::fake();
        Http::preventStrayRequests();
    }

    private function type(array $attributes = []): BookingType
    {
        return BookingType::factory()->create($attributes + ['timezone' => 'UTC', 'days' => [1], 'min_notice_hours' => 0, 'include_meet' => true, 'meet_url' => self::FIXED]);
    }

    private function book(BookingType $type): Booking
    {
        $this->post(route('pointy.book', $type->slug), ['starts_at' => '2026-11-23T09:00:00Z', 'guest_name' => 'Ann', 'guest_email' => 'ann@example.test', 'guest_timezone' => 'UTC'])->assertRedirect();

        return Booking::sole();
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'refresh', 'scope' => 'https://www.googleapis.com/auth/calendar.events']),
            'oauth2.googleapis.com/revoke' => Http::response(),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'event1', 'hangoutLink' => self::FRESH]),
        ]);
    }

    public function test_the_owner_connects_after_agreeing_at_google_and_can_disconnect(): void
    {
        $this->fakeGoogle();
        $this->actingAs($user = User::factory()->create());

        $location = $this->post(route('pointy.google.connect'))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        $this->assertSame(['offline', route('pointy.google.callback'), 'https://www.googleapis.com/auth/calendar.events'], [$query['access_type'], $query['redirect_uri'], $query['scope']]);

        $this->get(route('pointy.google.callback', ['code' => 'abc', 'state' => $query['state']]))->assertRedirect(route('pointy.index'));
        $connection = GoogleConnection::sole();
        $this->assertSame([$user->id, 'refresh'], [$connection->user_id, $connection->refresh_token]);
        $this->assertDatabaseMissing('google_connections', ['refresh_token' => 'refresh']);
        $this->get(route('pointy.index'))->assertSee('Disconnect');

        $this->delete(route('pointy.google.disconnect'))->assertRedirect(route('pointy.index'));
        $this->assertDatabaseCount('google_connections', 0);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'revoke'));
    }

    public function test_a_callback_with_a_wrong_state_connects_nothing(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('pointy.google.connect'));

        $this->get(route('pointy.google.callback', ['code' => 'abc', 'state' => 'forged']))->assertRedirect(route('pointy.index'))->assertSessionHasErrors('google');

        $this->assertDatabaseCount('google_connections', 0);
        Http::assertNothingSent();
    }

    public function test_a_booking_gets_its_own_meet_link_without_google_inviting_the_guest_and_cancelling_removes_the_event(): void
    {
        $this->fakeGoogle();
        $type = $this->type();
        GoogleConnection::factory()->create(['user_id' => $type->user_id]);

        $booking = $this->book($type);

        $this->assertSame([self::FRESH, 'event1'], [$booking->meeting_url, $booking->google_event_id]);
        $this->assertStringContainsString(self::FRESH, $booking->reminders()->sole()->notes);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'conferenceDataVersion=1') && ! isset($request['attendees']) && strtotime($request['start']['dateTime']) === strtotime('2026-11-23T09:00:00Z'));

        $this->post(route('pointy.cancel', $booking->token))->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), 'events/event1'));
    }

    public function test_when_google_refuses_the_booking_keeps_the_fixed_link_and_the_connection_is_flagged(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $type = $this->type();
        $connection = GoogleConnection::factory()->create(['user_id' => $type->user_id]);

        $booking = $this->book($type);

        $this->assertSame([self::FIXED, null], [$booking->meeting_url, $booking->google_event_id]);
        $this->assertTrue($connection->fresh()->needs_attention);
        $this->actingAs($type->user)->get(route('pointy.index'))->assertSee('needs attention');
    }

    public function test_google_is_left_alone_for_types_without_meet_and_for_owners_who_are_not_connected(): void
    {
        $type = $this->type(['include_meet' => false]);
        GoogleConnection::factory()->create(['user_id' => $type->user_id]);
        GoogleConnection::factory()->create();

        $this->assertNull($this->book($type)->meeting_url);
        Booking::query()->delete();
        $this->assertSame(self::FIXED, $this->book($this->type())->meeting_url);

        Http::assertNothingSent();
    }

    public function test_a_connected_owner_can_switch_meet_on_without_a_fixed_link(): void
    {
        $this->actingAs($user = User::factory()->create());
        config(['services.pointy.meet_url' => null]);
        $data = ['name' => 'Call', 'duration_minutes' => 30, 'timezone' => 'UTC', 'days' => [1], 'start_time' => '09:00', 'end_time' => '10:00', 'buffer_minutes' => 0, 'min_notice_hours' => 0, 'max_days_ahead' => 8, 'include_meet' => '1'];

        $this->post(route('pointy.types.store'), $data)->assertSessionHasErrors('meet_url');
        GoogleConnection::factory()->create(['user_id' => $user->id]);
        $this->post(route('pointy.types.store'), $data)->assertSessionHasNoErrors();
    }

    public function test_a_booking_is_not_listed_twice_when_its_google_event_is_in_the_calendar_feed(): void
    {
        Cache::flush();
        $type = $this->type(['name' => 'Intro']);
        CalendarSource::factory()->create(['user_id' => $type->user_id]);
        Booking::factory()->create(['booking_type_id' => $type->id, 'guest_name' => 'Ann', 'google_event_id' => 'event1', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
        $event = fn (string $uid, string $title) => "BEGIN:VEVENT\r\nUID:{$uid}\r\nSUMMARY:{$title}\r\nDTSTART:20261123T070000Z\r\nEND:VEVENT\r\n";
        Http::fake(['calendar.example.com/*' => Http::response("BEGIN:VCALENDAR\r\n".$event('event1@google.com', 'Copy from Google').$event('other@google.com', 'Dentist').'END:VCALENDAR')]);

        $titles = array_column(app(CalendarAgenda::class)->appointmentsToday($type->user), 'title');

        $this->assertEqualsCanonicalizing(['Dentist', 'Intro with Ann'], $titles);
    }

    public function test_the_privacy_page_is_public(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Google Calendar');
    }
}
