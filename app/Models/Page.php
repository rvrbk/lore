<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use App\Models\Scopes\VisiblePageScope;
use App\Services\Sql;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Page extends Model
{
    use BelongsToWorkspace, HasTags;

    /** @var array<string, array{label: string, title: string, body: string, tasks?: array<int, array{title: string, days: int, priority: string}>}> {{date}} is replaced when a page is created from a template; templates with tasks can also put those tasks on the board */
    public const TEMPLATES = [
        'runbook' => [
            'label' => 'Runbook',
            'title' => 'Runbook: ',
            'body' => "## Purpose\n\nWhat this procedure is for and when to use it.\n\n## Prerequisites\n\n- [ ] Access to …\n\n## Steps\n\n1. …\n2. …\n\n## Verify\n\nHow to confirm it worked.\n\n## Rollback\n\nHow to undo it.\n",
        ],
        'meeting-notes' => [
            'label' => 'Meeting notes',
            'title' => 'Meeting {{date}}',
            'body' => "**Date:** {{date}}\n**Attendees:** \n\n## Agenda\n\n- \n\n## Notes\n\n\n\n## Decisions\n\n- \n\n## Action items\n\n- [ ] \n",
        ],
        'incident-report' => [
            'label' => 'Incident report',
            'title' => 'Incident {{date}}: ',
            'body' => "**Date:** {{date}}\n**Status:** Investigating\n**Impact:** \n\n## Timeline\n\n- hh:mm: \n\n## Current understanding\n\n\n\n## Actions taken\n\n- \n\n## Next steps\n\n- [ ] \n",
        ],
        'post-mortem' => [
            'label' => 'Post-mortem',
            'title' => 'Post-mortem: ',
            'body' => "## Summary\n\nWhat happened, in two sentences.\n\n## Impact\n\nWho or what was affected, and for how long.\n\n## Root cause\n\n\n\n## What went well\n\n- \n\n## What went wrong\n\n- \n\n## Follow-ups\n\n- [ ] \n",
        ],
        'launch-site' => [
            'label' => 'Launch a new site',
            'title' => 'Launch: ',
            'body' => "## Checklist\n\n- [ ] Register the domain and point DNS at the server\n- [ ] Create the site folder and clone the repo under /var/www\n- [ ] Configure .env, database and run migrations\n- [ ] Set up the web server vhost and SSL certificate\n- [ ] Add the site under Server health (monitor, deploy folder, analytics)\n- [ ] Set up scheduler, queue worker and backups\n- [ ] Run a full smoke test of the main flows\n- [ ] Announce the launch\n\n## Notes\n\n",
            'tasks' => [
                ['title' => 'Register the domain and point DNS at the server', 'days' => 0, 'priority' => 'high'],
                ['title' => 'Create the site folder and clone the repo under /var/www', 'days' => 1, 'priority' => 'high'],
                ['title' => 'Configure .env, database and run migrations', 'days' => 1, 'priority' => 'high'],
                ['title' => 'Set up the web server vhost and SSL certificate', 'days' => 2, 'priority' => 'high'],
                ['title' => 'Add the site under Server health (monitor, deploy folder, analytics)', 'days' => 2, 'priority' => 'medium'],
                ['title' => 'Set up scheduler, queue worker and backups', 'days' => 3, 'priority' => 'medium'],
                ['title' => 'Run a full smoke test of the main flows', 'days' => 4, 'priority' => 'medium'],
                ['title' => 'Announce the launch', 'days' => 5, 'priority' => 'low'],
            ],
        ],
        'server-setup' => [
            'label' => 'Server setup',
            'title' => 'Server setup: ',
            'body' => "## Checklist\n\n- [ ] Create the deploy user and add SSH keys\n- [ ] Disable password login and root SSH\n- [ ] Enable the firewall (only 22, 80, 443)\n- [ ] Install PHP, Composer, Node, database and web server\n- [ ] Set up automatic security updates\n- [ ] Configure database backups and test a restore\n- [ ] Add the server to monitoring and resource alerts\n\n## Notes\n\n",
            'tasks' => [
                ['title' => 'Create the deploy user and add SSH keys', 'days' => 0, 'priority' => 'high'],
                ['title' => 'Disable password login and root SSH', 'days' => 0, 'priority' => 'high'],
                ['title' => 'Enable the firewall (only 22, 80, 443)', 'days' => 1, 'priority' => 'high'],
                ['title' => 'Install PHP, Composer, Node, database and web server', 'days' => 1, 'priority' => 'medium'],
                ['title' => 'Set up automatic security updates', 'days' => 2, 'priority' => 'medium'],
                ['title' => 'Configure database backups and test a restore', 'days' => 3, 'priority' => 'high'],
                ['title' => 'Add the server to monitoring and resource alerts', 'days' => 3, 'priority' => 'medium'],
            ],
        ],
        'client-onboarding' => [
            'label' => 'Client onboarding',
            'title' => 'Onboarding: ',
            'body' => "## Checklist\n\n- [ ] Send the welcome message and agree on the communication channel\n- [ ] Collect access (hosting, domain, analytics, repos)\n- [ ] Write down goals, scope and deadlines\n- [ ] Set up the project space, board and tags\n- [ ] Plan the first milestone and share it\n- [ ] Book the first review call\n\n## Notes\n\n",
            'tasks' => [
                ['title' => 'Send the welcome message and agree on the communication channel', 'days' => 0, 'priority' => 'medium'],
                ['title' => 'Collect access (hosting, domain, analytics, repos)', 'days' => 1, 'priority' => 'high'],
                ['title' => 'Write down goals, scope and deadlines', 'days' => 2, 'priority' => 'high'],
                ['title' => 'Set up the project space, board and tags', 'days' => 2, 'priority' => 'medium'],
                ['title' => 'Plan the first milestone and share it', 'days' => 5, 'priority' => 'medium'],
                ['title' => 'Book the first review call', 'days' => 7, 'priority' => 'low'],
            ],
        ],
    ];

    protected $fillable = ['space_id', 'parent_id', 'title', 'body', 'position', 'is_private'];

    protected $attributes = ['is_private' => false];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'pinned_at' => 'datetime',
            'viewed_at' => 'datetime',
        ];
    }

    /**
     * How fresh the page is, as a weather icon: sunny when edited this week, fog when untouched for months.
     *
     * @return array{icon: string, label: string}
     */
    public function weather(): array
    {
        $days = $this->updated_at?->diffInDays(now(), true) ?? 0;

        return match (true) {
            $days < 7 => ['icon' => '☀️', 'label' => 'Sunny: edited this week'],
            $days < 30 => ['icon' => '🌤️', 'label' => 'Fair: edited this month'],
            $days < 90 => ['icon' => '☁️', 'label' => 'Cloudy: untouched for over a month'],
            $days < 180 => ['icon' => '🌧️', 'label' => 'Rainy: untouched for over 3 months'],
            default => ['icon' => '🌫️', 'label' => 'Foggy: untouched for over 6 months'],
        };
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new VisiblePageScope);

        static::creating(function (Page $page) {
            // A page belongs to the workspace of its space, whoever or whatever creates it.
            $page->workspace_id = Space::withoutGlobalScopes()->whereKey($page->space_id)->value('workspace_id') ?? $page->workspace_id;
            $page->created_by ??= Auth::id();
        });
    }

    /** Only the creator may change who sees a page; anyone else could lock its creator out. */
    public function canChangePrivacy(User $user): bool
    {
        return ! $this->exists || $this->created_by === $user->id;
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /** @return BelongsTo<User, $this> who created the page; null for pages made by the system or by a user who was removed */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Page::class, 'parent_id')->orderBy('position')->orderBy('title');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class)->latest('id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** Ids of this page and everything below it, including pages the user cannot see, so moving a page never makes a loop. */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        $queue = [$this->id];
        while ($queue) {
            $children = static::withoutGlobalScope(VisiblePageScope::class)->whereIn('parent_id', $queue)->pluck('id')->all();
            $ids = array_merge($ids, $children);
            $queue = $children;
        }

        return $ids;
    }

    /** Ancestors from the root down to (not including) this page. */
    public function breadcrumbs(): array
    {
        $trail = [];
        $node = $this->parent;
        while ($node && count($trail) < 50) {
            array_unshift($trail, $node);
            $node = $node->parent;
        }

        return $trail;
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** Pages whose body links here with [[Title]] or [[Title|label]]. */
    public function backlinks(): Collection
    {
        $title = addcslashes($this->title, '%_\\');
        $like = Sql::like();

        return static::with('space')
            ->whereKeyNot($this->id)
            ->where(fn ($q) => $q
                ->whereRaw("body {$like} ? escape '\\'", ['%[['.$title.']]%'])
                ->orWhereRaw("body {$like} ? escape '\\'", ['%[['.$title.'|%']))
            ->orderBy('title')
            ->get();
    }

    public function html(): string
    {
        return static::render($this->body ?? '', $this->space);
    }

    /** The body as HTML that dompdf can print: it fetches no URLs and draws no form controls, and "create this page" links mean nothing on paper. */
    public function printableHtml(): string
    {
        $html = preg_replace_callback(
            '/<input\b[^>]*type="checkbox"[^>]*>/',
            fn (array $m) => str_contains($m[0], 'checked') ? '☑' : '☐',
            $this->html(),
        );
        $html = preg_replace('/<li>(\s*(?:<p>)?\s*)(?=[☐☑])/u', '<li class="task">$1', $html);
        $html = preg_replace('/<a\b[^>]*title="Page not found[^"]*"[^>]*>(.*?)<\/a>/s', '$1', $html);

        return static::inlineUploads($html, $this->workspace);
    }

    /** Put uploaded images inside the HTML, since dompdf fetches nothing. */
    public static function inlineUploads(string $html, ?Workspace $workspace): string
    {
        return preg_replace_callback('/<img\b[^>]*?src="[^"]*\/uploads\/([a-z0-9][a-z0-9._-]*)"[^>]*>/', function (array $m) use ($workspace) {
            $path = $workspace?->pageUploadPath($m[1]);
            $disk = Storage::disk('local');
            if ($path === null) {
                return $m[0];
            }

            $type = $disk->mimeType($path);
            // Without GD, dompdf throws on every image type except JPEG.
            if ($type !== 'image/jpeg' && ! extension_loaded('gd')) {
                return '<em>[Image not included: '.e($m[1]).']</em>';
            }

            // Dompdf fails on a WebP that GD cannot decode, such as an animated one.
            if ($type === 'image/webp' && ! rescue(fn () => imagecreatefromstring($disk->get($path)), false, false)) {
                return '<em>[Image not included: '.e($m[1]).']</em>';
            }

            return '<img src="data:'.$type.';base64,'.base64_encode($disk->get($path)).'">';
        }, $html);
    }

    /**
     * Render Markdown. [[Title]] links resolve to pages (preferring the given space);
     * unknown titles become "create this page" links.
     */
    public static function render(string $markdown, ?Space $space = null): string
    {
        return Str::markdown(static::linkWikiTitles($markdown, $space), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    private static function linkWikiTitles(string $markdown, ?Space $space): string
    {
        $segments = preg_split('/(```.*?```|~~~.*?~~~|`[^`\n]*`)/s', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pattern = '/\[\[([^\[\]|\n]{1,200})(?:\|([^\[\]\n]{1,200}))?\]\]/u';

        preg_match_all($pattern, implode('', array_filter($segments, fn ($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)), $found);
        if ($found[1] === []) {
            return $markdown;
        }

        $titles = collect($found[1])->map(fn ($t) => mb_strtolower(trim($t)))->unique()->values();
        $pages = static::whereIn(DB::raw('lower(title)'), $titles->all())->get()
            ->sortBy(fn (Page $p) => $space && $p->space_id === $space->id ? 0 : 1)
            ->unique(fn (Page $p) => mb_strtolower($p->title));
        $byTitle = $pages->keyBy(fn (Page $p) => mb_strtolower($p->title));

        foreach ($segments as $i => $segment) {
            if ($i % 2 === 1) {
                continue;
            }
            $segments[$i] = preg_replace_callback($pattern, function (array $m) use ($byTitle, $space) {
                $title = trim($m[1]);
                $label = trim($m[2] ?? '') !== '' ? trim($m[2]) : $title;
                $label = str_replace(['[', ']'], ['\\[', '\\]'], $label);
                $page = $byTitle->get(mb_strtolower($title));

                if ($page) {
                    return '['.$label.']('.route('pages.show', $page).')';
                }

                return $space
                    ? '['.$label.']('.route('pages.create', ['space' => $space, 'title' => $title]).' "Page not found: click to create it")'
                    : $label;
            }, $segment);
        }

        return implode('', $segments);
    }

    public function snippet(string $needle, int $radius = 70): string
    {
        $text = strip_tags($this->body ?? '');
        $pos = mb_stripos($text, $needle);
        if ($pos === false) {
            return Str::limit($text, $radius * 2);
        }
        $start = max(0, $pos - $radius);

        return ($start > 0 ? '…' : '').trim(mb_substr($text, $start, $radius * 2 + mb_strlen($needle))).'…';
    }
}
