<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\Monitor;
use App\Models\Reminder;
use App\Models\ServerMetric;
use App\Models\Task;
use App\Models\User;
use App\Services\CalendarAgenda;
use App\Services\ExpiryWatcher;
use App\Services\GoogleAnalytics;
use App\Services\Telegram;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lore:digest {--print : Show the message instead of sending it to Telegram}')]
#[Description('Send the morning digest to Telegram: today\'s appointments, what is due, what broke overnight and yesterday\'s traffic')]
class SendMorningDigest extends Command
{
    public function handle(Telegram $telegram, GoogleAnalytics $analytics, CalendarAgenda $agenda): int
    {
        if ($this->option('print')) {
            $user = User::oldest('id')->first();
            $this->line(strip_tags($user ? $this->message($analytics, $agenda, $user) : ''));

            return self::SUCCESS;
        }

        $recipients = User::whereNotNull('telegram_chat_id')->where('digest_subscribed', true)->get();
        if (! $telegram->isConfigured() || $recipients->isEmpty()) {
            $this->warn('Nobody with Telegram has subscribed to the digest, so there is nobody to send it to.');

            return self::SUCCESS;
        }

        $allSent = true;
        foreach ($recipients as $user) {
            $allSent = $telegram->sendTo($user, $this->message($analytics, $agenda, $user)) && $allSent;
        }

        return $allSent ? self::SUCCESS : self::FAILURE;
    }

    private function message(GoogleAnalytics $analytics, CalendarAgenda $agenda, User $user): string
    {
        $sections = ['☀️ <b>Good morning</b> · '.now()->format('l j F')];

        $workspace = $user->workspace;

        $sections[] = $workspace->hasModule('incidents') ? $this->health() : null;
        $sections[] = $this->appointments($agenda, $user);
        $sections[] = $this->reminders($user);
        $sections[] = $this->tasks($user);
        $sections[] = $workspace->hasModule('analytics') ? $this->traffic($analytics) : null;
        $sections[] = $workspace->hasModule('monitors') ? $this->expiries() : null;

        return implode("\n\n", array_filter($sections));
    }

    private function health(): string
    {
        $lines = [];
        $open = Incident::open()->orderBy('started_at')->get();
        $overnight = Incident::where('started_at', '>=', now()->subDay())->count();

        if ($open->isEmpty()) {
            $lines[] = '🟢 All sites up'.($overnight ? " · {$overnight} incident".($overnight === 1 ? '' : 's').' in the last 24 hours, all resolved' : ', no incidents overnight').'.';
        } else {
            $lines[] = '🔴 <b>'.$open->count().' open incident'.($open->count() === 1 ? '' : 's').'</b>';
            foreach ($open as $incident) {
                $lines[] = '• '.e($incident->title).' (for '.e($incident->duration()).')';
            }
        }

        $disk = ServerMetric::latest('recorded_at')->first();
        if ($disk?->disk_used_percent !== null) {
            $lines[] = 'Disk '.round($disk->disk_used_percent).'% used'.($disk->failed_jobs ? ' · '.$disk->failed_jobs.' failed job(s)' : '').'.';
        }

        return implode("\n", $lines);
    }

    private function appointments(CalendarAgenda $agenda, User $user): ?string
    {
        $items = $agenda->appointmentsToday($user);
        if ($items === []) {
            return null;
        }

        return "📅 <b>Today</b>\n".collect($items)->map(fn (array $item) => '• '.match (true) {
            $item['all_day'] => 'All day',
            $item['start']->lessThan(today()) => 'Until '.$item['end']->setTimezone(config('app.timezone'))->format('g:i A'),
            default => $item['start']->setTimezone(config('app.timezone'))->format('g:i A'),
        }.' · '.e($item['title']))->implode("\n");
    }

    private function reminders(User $user): string
    {
        $due = Reminder::open()->where('user_id', $user->id)->where('due_at', '<=', now()->endOfDay())->orderBy('due_at')->limit(10)->get();
        if ($due->isEmpty()) {
            return '⏰ No reminders due today.';
        }

        return "⏰ <b>Reminders</b>\n".$due->map(fn (Reminder $r) => '• '.e($r->title).' ('.($r->due_at->isToday() ? $r->due_at->format('g:i A') : 'overdue since '.$r->due_at->format('j M')).')')->implode("\n");
    }

    private function tasks(User $user): string
    {
        $open = Task::where('workspace_id', $user->workspace_id)->where('status', '!=', 'done');
        $attention = (clone $open)->whereNotNull('due_on')->whereDate('due_on', '<=', today())->orderBy('due_on')->limit(10)->get();
        $inProgress = (clone $open)->where('status', 'in_progress')->count();

        $lines = ['📋 <b>Kanban</b> · '.$inProgress.' in progress'];
        foreach ($attention as $task) {
            $lines[] = '• '.e($task->title).' ('.($task->isOverdue() ? 'overdue since '.$task->due_on->format('j M') : 'due today').')';
        }

        return implode("\n", $lines);
    }

    private function traffic(GoogleAnalytics $analytics): ?string
    {
        $summary = $analytics->summary();
        if (! $summary) {
            return null;
        }

        $lines = ['📈 <b>Yesterday\'s visitors</b>'];
        foreach ($summary as $site) {
            if ($site['users'] !== null) {
                $lines[] = '• '.e($site['name']).': '.number_format($site['daily'][5] ?? 0);
            }
        }

        return count($lines) > 1 ? implode("\n", $lines) : null;
    }

    private function expiries(): ?string
    {
        $soon = Monitor::all()->flatMap(fn (Monitor $monitor) => array_filter([
            $monitor->ssl_expires_at ? ['label' => "{$monitor->name} SSL (not renewing)", 'at' => $monitor->ssl_expires_at, 'days' => ExpiryWatcher::SSL_INCIDENT_DAYS] : null,
            $monitor->domain_expires_at ? ['label' => "{$monitor->name} domain", 'at' => $monitor->domain_expires_at, 'days' => 30] : null,
        ]))->filter(fn (array $item) => $item['at']->lte(now()->addDays($item['days'])))->sortBy('at');

        if ($soon->isEmpty()) {
            return null;
        }

        return "🔐 <b>Expiring soon</b>\n".$soon->map(fn (array $item) => '• '.e($item['label']).' on '.$item['at']->format('j M'))->implode("\n");
    }
}
