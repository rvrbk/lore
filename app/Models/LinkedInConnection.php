<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\LinkedInConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A user's permission for Lore to post on their company pages. The token is stored encrypted and lasts 60 days. */
class LinkedInConnection extends Model
{
    /** @use HasFactory<LinkedInConnectionFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'linkedin_connections';

    protected $fillable = ['user_id', 'access_token', 'expires_at', 'needs_attention'];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'expires_at' => 'datetime', 'needs_attention' => 'boolean'];
    }

    public function isUsable(): bool
    {
        return ! $this->needs_attention && $this->expires_at->isFuture();
    }
}
