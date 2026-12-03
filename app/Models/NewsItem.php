<?php

namespace App\Models;

use Database\Factories\NewsItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A relevant news item harvested and scored by the nwsfd app, pushed to Lore. Stored only; the map ticker does not show it.
 */
class NewsItem extends Model
{
    /** @use HasFactory<NewsItemFactory> */
    use HasFactory;

    /** Items older than this many days are dropped on the next push. */
    public const KEEP_DAYS = 7;

    protected $fillable = ['external_id', 'title', 'source_name', 'region', 'category', 'url', 'relevance', 'is_alert', 'published_at'];

    protected function casts(): array
    {
        return ['is_alert' => 'boolean', 'published_at' => 'datetime'];
    }
}
