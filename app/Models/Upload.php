<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasTags;
use App\Services\ImageConverter;
use App\Services\Sql;
use Database\Factories\UploadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/** A file kept in the Assets section, or in the Files of a contact when it has one: it belongs to the workspace and remembers who uploaded it. Its category is plain text: a category exists while an upload uses it. */
class Upload extends Model
{
    /** @use HasFactory<UploadFactory> */
    use BelongsToWorkspace, HasFactory, HasTags;

    protected $fillable = ['user_id', 'workspace_id', 'contact_id', 'title', 'description', 'category', 'path', 'original_name', 'size', 'sha256'];

    /** @return BelongsTo<User, $this> who uploaded the file */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Contact, $this> the contact whose Files hold this file, when it is not an asset */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * Only the files of the Assets section: a file filed under a contact is not an asset.
     *
     * @param  Builder<Upload>  $query
     */
    public function scopeInLibrary(Builder $query): void
    {
        $query->whereNull('contact_id');
    }

    /** Raster images can be converted to another format and size; other files are only served as they are. */
    public function isConvertibleImage(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), ImageConverter::SOURCE_EXTENSIONS, true);
    }

    public function isShared(): bool
    {
        return $this->share_token !== null;
    }

    /** Makes the file public through a new link; an earlier link stops working. */
    public function startSharing(): void
    {
        $this->forceFill(['share_token' => Str::lower(Str::random(32))])->save();
    }

    public function stopSharing(): void
    {
        $this->forceFill(['share_token' => null])->save();
    }

    public function shareUrl(): ?string
    {
        return $this->share_token === null ? null : route('shared.show', $this->share_token);
    }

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
        return static::query()->inLibrary()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all();
    }
}
