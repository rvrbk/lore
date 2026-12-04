<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Str;

class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    public const MAX_PER_ITEM = 10;

    protected $fillable = ['name'];

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    public function pages(): MorphToMany
    {
        return $this->morphedByMany(Page::class, 'taggable');
    }

    public function tasks(): MorphToMany
    {
        return $this->morphedByMany(Task::class, 'taggable');
    }

    public function reminders(): MorphToMany
    {
        return $this->morphedByMany(Reminder::class, 'taggable');
    }

    public function uploads(): MorphToMany
    {
        return $this->morphedByMany(Upload::class, 'taggable');
    }

    /**
     * Turn "Ops, #on call, ops" into ['ops', 'on-call'].
     *
     * @param  string|array<int, string>|null  $input
     * @return array<int, string>
     */
    public static function normalize(string|array|null $input): array
    {
        $parts = is_array($input) ? $input : explode(',', (string) $input);

        return collect($parts)
            ->map(fn ($part) => Str::limit(Str::slug(ltrim(trim((string) $part), '#')), 30, ''))
            ->filter()
            ->unique()
            ->take(self::MAX_PER_ITEM)
            ->values()
            ->all();
    }

    /**
     * Pull "#word" tags out of free text; ignores "C#", URL anchors and bare issue numbers like "#12".
     *
     * @return array<int, string>
     */
    public static function fromHashtags(?string $text): array
    {
        preg_match_all('/(?<![\w&#\/])#([\p{L}\p{N}_-]+)/u', (string) $text, $matches);

        return self::normalize(array_filter($matches[1], fn (string $word) => ! ctype_digit($word)));
    }
}
