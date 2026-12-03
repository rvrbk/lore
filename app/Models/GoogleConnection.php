<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\GoogleConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's permission for Lore to manage events in their Google Calendar. The token is stored encrypted.
 */
class GoogleConnection extends Model
{
    /** @use HasFactory<GoogleConnectionFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = ['user_id', 'refresh_token', 'needs_attention'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'needs_attention' => 'boolean'];
    }
}
