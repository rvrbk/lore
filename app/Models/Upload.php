<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasTags;
use App\Services\Sql;
use Database\Factories\UploadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/** A file kept in the Uploads section. Its category is plain text: a category exists while an upload uses it. */
class Upload extends Model
{
    /** @use HasFactory<UploadFactory> */
    use BelongsToUser, HasFactory, HasTags;

    protected $fillable = ['user_id', 'title', 'description', 'category', 'path', 'original_name', 'size', 'sha256'];

    public function humanSize(): string
    {
        return Number::fileSize($this->size, maxPrecision: 1);
    }

    /**
     * Uploads whose title, description, filename, category or tags contain the text.
     *
     * @param  Builder<Upload>  $query
     */
    public function scopeMatching(Builder $query, ?string $text): void
    {
        $text = trim((string) $text);
        if ($text === '') {
            return;
        }

        // An explicit escape character, so "%" and "_" match literally on SQLite as well as PostgreSQL.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
        $matches = Sql::like()." ? escape '!'";

        $query->where(function (Builder $where) use ($like, $matches): void {
            foreach (['title', 'description', 'original_name', 'category'] as $column) {
                $where->orWhereRaw($column.' '.$matches, [$like]);
            }
            $where->orWhereHas('tags', fn (Builder $tags) => $tags->whereRaw('name '.$matches, [$like]));
        });
    }

    /**
     * The categories in use by the uploads this request may see.
     *
     * @return list<string>
     */
    public static function categories(): array
    {
        return static::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all();
    }
}
