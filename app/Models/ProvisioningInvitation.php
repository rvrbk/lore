<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\ProvisioningInvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record that a one-time link was asked for on Flowline or VSLA: who it was for, and when it lapses. The link itself is never kept, so it cannot leak from here.
 */
class ProvisioningInvitation extends Model
{
    /** @use HasFactory<ProvisioningInvitationFactory> */
    use BelongsToWorkspace, HasFactory;

    public const KIND_FLOWLINE_ADMIN = 'flowline_admin';

    public const KIND_VSLA_GROUP = 'vsla_group';

    public const KINDS = [
        self::KIND_FLOWLINE_ADMIN => 'Flowline admin',
        self::KIND_VSLA_GROUP => 'VSLA officer',
    ];

    protected $fillable = ['workspace_id', 'user_id', 'kind', 'email', 'target_name', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function hasExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** @return BelongsTo<User, $this> the member who asked for the link */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
