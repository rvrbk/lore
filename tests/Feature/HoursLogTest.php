<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\JournalEntry;
use App\Models\Reminder;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use App\Services\Hours\Duration;
use App\Services\Hours\HoursLog;
use App\Services\Hours\HoursReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HoursLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private HoursLog $hours;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        $this->actingAs($this->user);
        ChartOfAccounts::ensureFor($this->user);
        $this->hours = app(HoursLog::class);
        $this->client = $this->hours->addClient($this->user, ['name' => 'Acme Example', 'rate' => 8500]);
    }

    private function log(array $data = []): TimeEntry
    {
        return $this->hours->log($this->user, $data + ['date' => '2026-12-01', 'minutes' => 60, 'description' => 'Work', 'client_id' => $this->client->id]);
    }

    private function bill(string $until = '2026-12-03', string $key = 'bill-1', ?string $fingerprint = null): JournalEntry
    {
        $entries = $this->hours->unbilled($this->client, $until);

        return $this->hours->bill($this->user, $fingerprint ?? $this->hours->fingerprint($entries), $this->client, $until, $key, fn () => app(Bookings::class)->income($this->user, [
            'date' => '2026-12-03', 'description' => 'Hours', 'counterparty' => 'Acme Example', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => $this->hours->amount($entries) ?: 100, 'category' => '8000', 'paid' => 'unpaid', 'request_key' => $key,
        ]));
    }

    public function test_hours_with_a_client_are_unbilled_and_others_are_not_billable(): void
    {
        $this->assertSame('unbilled', $this->log()->state());
        $this->assertSame('not_billable', $this->log(['billable' => false])->state());
        $this->assertSame('not_billable', $this->log(['client_id' => null, 'billable' => true])->state());
    }

    public function test_billing_links_the_hours_and_locks_them(): void
    {
        $time = $this->log();
        $entry = $this->bill();

        $this->assertSame('billed', $time->refresh()->state());
        $this->assertSame($entry->id, $time->journal_entry_id);
        $this->expectException(ValidationException::class);
        $this->hours->delete($time);
    }

    public function test_billing_the_same_form_twice_books_once(): void
    {
        $this->log();
        $fingerprint = $this->hours->fingerprint($this->hours->unbilled($this->client, '2026-12-03'));

        $first = $this->bill(fingerprint: $fingerprint);
        $second = $this->hours->bill($this->user, $fingerprint, $this->client, '2026-12-03', 'bill-1', fn () => $first);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_hours_changed_since_the_form_was_opened_refuse_the_booking(): void
    {
        $time = $this->log();
        $fingerprint = $this->hours->fingerprint($this->hours->unbilled($this->client, '2026-12-03'));
        $this->hours->update($time, ['minutes' => 90]);

        try {
            $this->bill(fingerprint: $fingerprint);
            $this->fail('Billed hours that had changed.');
        } catch (ValidationException) {
            $this->assertSame(0, JournalEntry::count());
            $this->assertSame('unbilled', $time->refresh()->state());
        }
    }

    public function test_deleting_the_income_entry_makes_the_hours_unbilled_and_editing_it_keeps_them_billed(): void
    {
        $time = $this->log();
        $entry = $this->bill();
        $bookings = app(Bookings::class);

        $new = $bookings->replace($entry, null, fn () => $bookings->income($this->user, [
            'date' => '2026-12-03', 'description' => 'Hours, discounted', 'counterparty' => 'Acme Example', 'country' => 'NL',
            'treatment' => 'sale_nl_21', 'amount' => 5000, 'category' => '8000', 'paid' => 'unpaid',
        ]));
        $this->assertSame($new->id, $time->refresh()->journal_entry_id);
        $this->assertSame('billed', $time->state());

        $bookings->reverse($new);
        $this->assertSame('unbilled', $time->refresh()->state());
        $this->assertCount(1, $this->hours->unbilled($this->client, '2026-12-03'));
    }

    public function test_hours_can_be_marked_billed_without_a_booking_and_undone(): void
    {
        $early = $this->log(['date' => '2026-11-01']);
        $late = $this->log(['date' => '2026-12-02']);

        $this->assertSame(1, $this->hours->markBilled($this->client, '2026-11-30'));
        $this->assertSame(['billed', 'unbilled'], [$early->refresh()->state(), $late->refresh()->state()]);

        $this->hours->unmarkBilled($early);
        $this->assertSame('unbilled', $early->refresh()->state());
    }

    public function test_the_amount_is_rounded_once_on_the_total(): void
    {
        // 3 x 1 minute at 85,00 is 4,25; rounding each (1,42) would give 4,26.
        foreach (range(1, 3) as $i) {
            $this->log(['minutes' => 1]);
        }

        $this->assertSame(425, $this->hours->amount($this->hours->unbilled($this->client, '2026-12-03')));
    }

    public function test_a_new_client_rate_leaves_logged_hours_alone(): void
    {
        $time = $this->log();
        $this->hours->updateClient($this->client, ['rate' => 9000]);
        $this->hours->update($time, ['description' => 'Reworded']);

        $this->assertSame(8500, $time->refresh()->rate);
        $this->assertSame(9000, $this->log()->rate);
    }

    public function test_a_day_cannot_hold_more_than_24_hours(): void
    {
        $this->log(['minutes' => 1440]);

        $this->expectException(ValidationException::class);
        $this->log(['minutes' => 1]);
    }

    public function test_an_archived_client_takes_no_new_hours(): void
    {
        $this->hours->updateClient($this->client, ['archived' => true]);

        $this->expectException(ValidationException::class);
        $this->log();
    }

    public function test_a_repeated_request_key_logs_once(): void
    {
        $this->assertTrue($this->log(['request_key' => 'k'])->is($this->log(['request_key' => 'k'])));
        $this->assertSame(1, TimeEntry::count());
    }

    public function test_the_summary_counts_all_hours_of_the_calendar_year(): void
    {
        $this->log(['date' => '2026-01-05', 'minutes' => 120]);
        $this->log(['client_id' => null, 'minutes' => 30]);
        $this->log(['date' => '2025-12-31', 'minutes' => 600]);

        $summary = $this->hours->summary($this->user, 2026);

        $this->assertSame([150, 120, 30, 73500], [$summary['minutes'], $summary['client_minutes'], $summary['other_minutes'], $summary['target_minutes']]);
        $this->assertSame([120, 30], [$summary['months'][1], $summary['months'][12]]);
        // Unbilled is not limited to the year.
        $this->assertSame(720, $summary['unbilled'][0]['minutes']);
    }

    /** @return array<string, array{string, int}> */
    public static function durations(): array
    {
        return ['clock' => ['1:30', 90], 'comma' => ['1,5', 90], 'point' => ['1.25', 75], 'whole' => ['2', 120]];
    }

    #[DataProvider('durations')]
    public function test_typed_durations_are_minutes(string $typed, int $minutes): void
    {
        $this->assertSame($minutes, Duration::parse($typed));
    }

    #[DataProvider('badDurations')]
    public function test_unreadable_durations_are_refused(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);
        Duration::parse($typed);
    }

    /** @return array<string, array{string}> */
    public static function badDurations(): array
    {
        return ['zero' => ['0'], 'over a day' => ['25'], 'minutes past 59' => ['1:75'], 'words' => ['abc']];
    }

    public function test_the_weekly_reminder_is_made_once_and_stays_deleted(): void
    {
        app(HoursReminder::class)->ensure($this->user);
        $reminder = Reminder::where('title', 'Log your hours for this week')->sole();

        $this->assertSame(['weekly', '2026-12-04 16:00'], [$reminder->recurrence, $reminder->due_at->format('Y-m-d H:i')]);

        $reminder->delete();
        app(HoursReminder::class)->ensure($this->user->fresh());
        $this->assertSame(0, Reminder::count());
    }
}
