<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\PdfStyle;
use Database\Factories\SocialPostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A LinkedIn post about one of the projects: a text and the slides of its infographic. */
class SocialPost extends Model
{
    /** @use HasFactory<SocialPostFactory> */
    use BelongsToUser, HasFactory;

    /** The projects posted about, each with its day of the week (1 is Monday). */
    public const PROJECTS = ['crowded-airport' => 1, 'verbeek-ug' => 3, 'job-scout' => 5];

    public const STATUSES = [
        'queued' => 'Queued',
        'held' => 'Held',
        'publishing' => 'Publishing',
        'handover' => 'Post it by hand',
        'published' => 'Published',
        'failed' => 'Failed',
    ];

    /** LinkedIn's limit on the text of a post. */
    public const MAX_BODY = 3000;

    protected $fillable = ['user_id', 'project', 'subject', 'body', 'slides', 'scheduled_at', 'status', 'previewed_at', 'published_at', 'linkedin_urn', 'error'];

    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return ['slides' => 'array', 'scheduled_at' => 'datetime', 'previewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function style(): PdfStyle
    {
        return PdfStyle::from($this->project);
    }

    public function filename(): string
    {
        return $this->project.'-'.(Str::slug($this->subject) ?: 'post').'.pdf';
    }

    /** A published post, or one on its way out, can no longer be changed. */
    public function isEditable(): bool
    {
        return ! in_array($this->status, ['publishing', 'published'], true);
    }

    /** Saves changes; a new text, infographic or time is previewed again before it goes out. */
    public function revise(array $changes): void
    {
        $this->fill($changes);
        if ($this->isDirty(['body', 'slides', 'scheduled_at'])) {
            $this->previewed_at = null;
        }
        $this->save();
    }
}
