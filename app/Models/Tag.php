<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Tags on at least one item the current user can see.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where(fn (Builder $where) => $where
            ->whereHas('pages')
            ->orWhereHas('tasks')
            ->orWhereHas('reminders')
            ->orWhereHas('uploads')
            ->orWhereHas('contacts'));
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

    public function contacts(): MorphToMany
    {
        return $this->morphedByMany(Contact::class, 'taggable');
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

    /** A "#word" that is a tag; not "C#", a URL anchor or "##". */
    private const HASHTAG = '(?<![\w&#\/])#([\p{L}\p{N}_-]+)';

    /** Markdown where a "#word" has to stay as typed: code, links, [[wiki links]] and bare URLs. */
    private const VERBATIM = '/(^[ \t]*(?:```|~~~).*?(?:^[ \t]*(?:```|~~~)|\z)|^(?: {4}|\t)(?![ \t]*(?:[-*+]|\d+\.) ).*$|`[^`\n]*`|\[\[[^\]\n]*\]\]|\]\([^)\n]*\)|^ {0,3}\[[^\]\n]+\]:.*$|<[^>\n]*>|\bhttps?:\/\/\S+)/msu';

    /**
     * Move the "#word" tags typed in the given fields into the tag list: they are taken out of the text.
     * A word stays in the text when it cannot be saved as a tag, or when it is all the title has.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $fields
     * @param  string|array<int, string>|null  $tags  the tags the item has besides those in the text
     * @return array{0: array<string, mixed>, 1: array<int, string>} the cleaned data and all tag names
     */
    public static function liftHashtags(array $data, array $fields, string|array|null $tags): array
    {
        $texts = array_filter(array_intersect_key($data, array_flip($fields)), 'is_string');
        $found = array_merge([], ...array_values(array_map(self::fromHashtags(...), $texts)));
        $all = self::normalize(array_merge(self::normalize($tags), $found));

        foreach ($texts as $field => $text) {
            $cleaned = self::withoutHashtags($text, $all);

            if ($field !== 'title' || $cleaned !== '') {
                $data[$field] = $cleaned;
            }
        }

        return [$data, $all];
    }

    /**
     * Pull "#word" tags out of free text; ignores "C#", URL anchors and bare issue numbers like "#12".
     *
     * @return array<int, string>
     */
    public static function fromHashtags(?string $text): array
    {
        $prose = preg_replace(self::VERBATIM, ' ', (string) $text);
        preg_match_all('/'.self::HASHTAG.'/u', (string) $prose, $matches);

        return self::normalize(array_filter($matches[1], self::isTagWord(...)));
    }

    /** Bare numbers are issue references and "#ff0000" is a colour. */
    private static function isTagWord(string $word): bool
    {
        return ! ctype_digit($word) && ! preg_match('/^(?=.*\d)(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $word);
    }

    /** @param  array<int, string>  $names  only the hashtags saved under one of these names are removed */
    private static function withoutHashtags(string $text, array $names): string
    {
        $segments = preg_split(self::VERBATIM, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $removed = false;

        foreach ($segments as $i => $segment) {
            if ($i % 2 === 1) {
                continue;
            }

            // The space before the word goes with it, or the space after it when the word starts a line.
            $segments[$i] = preg_replace_callback('/([ \t]*)'.self::HASHTAG.'([ \t]*)/u', function (array $m) use ($names, &$removed, $segment) {
                [$match, $offset] = $m[0];
                $name = self::normalize($m[2][0])[0] ?? null;

                if (! self::isTagWord($m[2][0]) || ! in_array($name, $names, true)) {
                    return $match;
                }
                $removed = true;
                $startsLine = $offset === 0 || $segment[$offset - 1] === "\n";

                return $startsLine ? $m[1][0] : $m[3][0];
            }, $segment, flags: PREG_OFFSET_CAPTURE);
        }

        return $removed ? rtrim(implode('', $segments)) : $text;
    }
}
