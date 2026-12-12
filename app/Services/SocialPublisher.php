<?php

namespace App\Services;

use App\Models\LinkedInConnection;
use App\Models\Reminder;
use App\Models\SocialPost;
use Throwable;

/**
 * Moves queued posts along: a Telegram preview a day ahead, then publication at the scheduled time. A post nobody
 * could have seen coming is never published.
 */
class SocialPublisher
{
    public const PREVIEW_HOURS = 24;

    /** The shortest time between the preview and publication. */
    public const VETO_HOURS = 12;

    /** A post this late is held rather than sent out at an odd moment. */
    public const STALE_DAYS = 3;

    /** Fewer queued posts than this, one week's worth at two a day, asks for a new batch. */
    public const LOW_QUEUE = 14;

    /** How long before the token expires the reminder to reconnect appears. */
    public const RECONNECT_DAYS = 7;

    public function __construct(private Telegram $telegram, private LinkedIn $linkedIn, private SocialInfographic $infographic) {}

    public function run(): void
    {
        $this->previewUpcoming();
        $this->publishDue();
        $this->remind();
    }

    private function previewUpcoming(): void
    {
        $posts = SocialPost::with('user')->where('status', 'queued')->whereNull('previewed_at')
            ->where('scheduled_at', '<=', now()->addHours(self::PREVIEW_HOURS))->orderBy('scheduled_at')->get();

        foreach ($posts as $post) {
            $when = $post->scheduled_at->max(now()->addHours(self::VETO_HOURS))->format('l j M, g:i A');
            $how = $this->linkedIn->canPublish($post) ? "Goes out {$when}" : "Yours to post by hand from {$when}";

            if ($this->send($post, "{$how}. Hold or edit it:\n".route('social.edit', $post))) {
                $post->update(['previewed_at' => now()]);
            }
        }
    }

    private function publishDue(): void
    {
        $posts = SocialPost::with('user')->where('status', 'queued')
            ->where('scheduled_at', '<=', now())->where('previewed_at', '<=', now()->subHours(self::VETO_HOURS))
            ->orderBy('scheduled_at')->get();

        foreach ($posts as $post) {
            if ($post->scheduled_at->lt(now()->subDays(self::STALE_DAYS))) {
                $post->update(['status' => 'held', 'error' => 'Its time passed more than '.self::STALE_DAYS.' days ago.']);

                continue;
            }

            // Claimed first, so a second run can never publish the same post twice.
            if (SocialPost::whereKey($post->id)->where('status', 'queued')->update(['status' => 'publishing']) === 1) {
                $this->publish($post->refresh());
            }
        }
    }

    private function publish(SocialPost $post): void
    {
        if (! $this->linkedIn->canPublish($post)) {
            $sent = $this->send($post, "Post this on LinkedIn now, then mark it as posted:\n".route('social.index'));
            $post->update(['status' => $sent ? 'handover' : 'queued']);

            return;
        }

        try {
            $urn = $this->linkedIn->publish($post, $this->infographic->render($post), $this->infographic->altText($post));
        } catch (Throwable $exception) {
            report($exception);
            // Not retried on its own: LinkedIn may have accepted it before the error.
            $post->update(['status' => 'failed', 'error' => str($exception->getMessage())->limit(480)->value()]);
            $this->telegram->sendTo($post->user, '⚠️ LinkedIn post "'.e($post->subject).'" failed. Check the page, then retry in Lore: '.route('social.index'));

            return;
        }

        $post->update(['status' => 'published', 'published_at' => now(), 'linkedin_urn' => $urn, 'error' => null]);
    }

    /** The note, the text exactly as it will be posted, and the infographic. */
    private function send(SocialPost $post, string $note): bool
    {
        $heading = '<b>LinkedIn · '.e($post->style()->label()).' · '.e($post->subject).'</b>';

        return $this->telegram->sendTo($post->user, $heading."\n".e($note))
            && $this->telegram->sendTo($post->user, e($post->body))
            && $this->telegram->sendDocumentTo($post->user, $post->filename(), $this->infographic->render($post));
    }

    /** Reminders for the two things only the owner can do: ask for more posts and reconnect LinkedIn. */
    private function remind(): void
    {
        $owners = SocialPost::distinct()->pluck('user_id');
        foreach ($owners as $userId) {
            $queued = SocialPost::where('user_id', $userId)->where('status', 'queued')->count();
            if ($queued < self::LOW_QUEUE) {
                $this->remindOnce($userId, 'LinkedIn queue is running low', "{$queued} post(s) left. Ask Claude: \"queue the next month of LinkedIn posts in Lore\".");
            }
        }

        foreach (LinkedInConnection::where('expires_at', '<=', now()->addDays(self::RECONNECT_DAYS))->get() as $connection) {
            $this->remindOnce($connection->user_id, 'Reconnect LinkedIn', 'The connection expires '.$connection->expires_at->format('j M').'. Reconnect at '.route('social.index'));
        }
    }

    /** Not repeated while one is open, nor within a week of the last. */
    private function remindOnce(int $userId, string $title, string $notes): void
    {
        $exists = Reminder::where('user_id', $userId)->where('title', $title)
            ->where(fn ($query) => $query->whereNull('completed_at')->orWhere('created_at', '>=', now()->subWeek()))
            ->exists();

        if (! $exists) {
            Reminder::create(['user_id' => $userId, 'title' => $title, 'notes' => $notes, 'due_at' => now()]);
        }
    }
}
