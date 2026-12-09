<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CalendarSource;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The next few days at a glance for the dashboard: events from the ICS feeds, Pointy bookings, open reminders and tasks that are due.
 */
class CalendarAgenda
{
    /** Days shown, today included. */
    public const DAYS = 6;

    /** Days in the overview under the agenda, which starts the day after the agenda ends. */
    public const OVERVIEW_DAYS = 14;

    /** Default colour of what Lore adds to the agenda itself, as shown in the legend; the signed-in user can pick their own. */
    public const COLORS = ['Pointy' => '#34d399', 'Reminder' => '#fbbf24', 'Task' => '#38bdf8'];

    public function __construct(private IcsCalendar $calendar) {}

    /**
     * The colour of each kind of item Lore adds itself, the signed-in user's own pick where they made one.
     *
     * @return array<string, string>
     */
    public function colors(): array
    {
        return array_merge(self::COLORS, array_intersect_key(Auth::user()?->calendar_colors ?? [], self::COLORS));
    }

    /**
     * @return array<int, array{date: CarbonImmutable, items: array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>}>
     */
    public function days(): array
    {
        return $this->window(0, self::DAYS);
    }

    /**
     * The days after the agenda ends, only those with something planned.
     *
     * @return array<int, array{date: CarbonImmutable, items: array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>}>
     */
    public function overview(): array
    {
        return array_values(array_filter($this->window(self::DAYS, self::OVERVIEW_DAYS), fn (array $day) => $day['items'] !== []));
    }

    /**
     * @return array<int, array{date: CarbonImmutable, items: array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>}>
     */
    private function window(int $startOffset, int $length): array
    {
        $from = CarbonImmutable::now()->startOfDay()->addDays($startOffset);
        $to = $from->addDays($length);
        $items = [...$this->feedEvents($from, $to), ...$this->bookings($from, $to), ...$this->reminders($from, $to), ...$this->tasks($from, $to)];

        $days = [];
        for ($offset = 0; $offset < $length; $offset++) {
            $dayStart = $from->addDays($offset);
            $dayEnd = $dayStart->addDay();
            $dayItems = array_values(array_filter($items, fn (array $item) => $item['start']->lessThan($dayEnd) && ($item['end']->greaterThan($dayStart) || $item['start']->greaterThanOrEqualTo($dayStart))));
            usort($dayItems, fn (array $a, array $b) => [! $a['all_day'], $a['start']->getTimestamp()] <=> [! $b['all_day'], $b['start']->getTimestamp()]);
            $days[] = ['date' => $dayStart, 'items' => $dayItems];
        }

        return $days;
    }

    /**
     * One person's calendar events and Pointy bookings for today, all-day events first. Safe to call from the console, where nothing is scoped to a user.
     *
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>
     */
    public function appointmentsToday(User $user): array
    {
        $from = CarbonImmutable::now()->startOfDay();
        $to = $from->addDay();
        $items = [...$this->feedEvents($from, $to, $user), ...$this->bookings($from, $to, $user)];
        usort($items, fn (array $a, array $b) => [! $a['all_day'], $a['start']->getTimestamp()] <=> [! $b['all_day'], $b['start']->getTimestamp()]);

        return $items;
    }

    /**
     * Downloads every feed and keeps the copy. A feed that fails keeps its last good copy.
     */
    public function refresh(): void
    {
        foreach (CalendarSource::all() as $source) {
            $this->fetch($source);
        }
    }

    /**
     * The feed's text from the cache, downloading it the first time.
     */
    private function body(CalendarSource $source): ?string
    {
        return Cache::get($source->cacheKey()) ?? $this->fetch($source);
    }

    private function fetch(CalendarSource $source): ?string
    {
        try {
            $response = Http::timeout(10)->get(preg_replace('#^webcal://#i', 'https://', $source->url));
        } catch (Throwable) {
            return null;
        }

        if ($response->failed() || ! str_contains($response->body(), 'BEGIN:VCALENDAR')) {
            return null;
        }

        Cache::forever($source->cacheKey(), $response->body());

        return $response->body();
    }

    /**
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>
     */
    private function feedEvents(CarbonImmutable $from, CarbonImmutable $to, ?User $owner = null): array
    {
        // Bookings that Pointy put in Google Calendar come back through the feed; they are listed once, as bookings.
        $ownEvents = Booking::whereNotNull('google_event_id')->pluck('google_event_id')->map(fn (string $id) => $id.'@google.com')->flip();
        $items = [];
        foreach (CalendarSource::when($owner, fn ($query) => $query->where('user_id', $owner->id))->orderBy('name')->get() as $source) {
            $body = $this->body($source);
            if ($body === null) {
                continue;
            }
            foreach ($this->calendar->eventsBetween($body, $from, $to) as $event) {
                if ($ownEvents->has($event['uid'])) {
                    continue;
                }
                $items[] = [...$event, 'color' => $source->color, 'kind' => $source->name];
            }
        }

        return $items;
    }

    /**
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>
     */
    private function bookings(CarbonImmutable $from, CarbonImmutable $to, ?User $owner = null): array
    {
        return Booking::active()->when($owner, fn ($query) => $query->where('user_id', $owner->id))->with('type')->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get()
            ->map(fn (Booking $booking) => [
                'title' => $booking->type->name.' with '.$booking->guest_name,
                'start' => CarbonImmutable::instance($booking->starts_at),
                'end' => CarbonImmutable::instance($booking->ends_at),
                'all_day' => false,
                'location' => $booking->meeting_url,
                'color' => $this->colors()['Pointy'],
                'kind' => 'Pointy',
            ])->all();
    }

    /**
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>
     */
    private function reminders(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Reminder::open()->whereNull('booking_id')->where('due_at', '>=', $from)->where('due_at', '<', $to)->get()
            ->map(fn (Reminder $reminder) => [
                'title' => $reminder->title,
                'start' => CarbonImmutable::instance($reminder->due_at),
                'end' => CarbonImmutable::instance($reminder->due_at),
                'all_day' => false,
                'location' => null,
                'color' => $this->colors()['Reminder'],
                'kind' => 'Reminder',
            ])->all();
    }

    /**
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, color: string, kind: string}>
     */
    private function tasks(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Task::where('status', '!=', 'done')->whereDate('due_on', '>=', $from->toDateString())->whereDate('due_on', '<', $to->toDateString())->get()
            ->map(fn (Task $task) => [
                'title' => $task->title,
                'start' => CarbonImmutable::parse($task->due_on->toDateString()),
                'end' => CarbonImmutable::parse($task->due_on->toDateString())->addDay(),
                'all_day' => true,
                'location' => null,
                'color' => $this->colors()['Task'],
                'kind' => 'Task',
            ])->all();
    }
}
