<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone hours are worked for. It belongs to the workspace, is owned by the member who added it, and is never deleted, so old hours keep their name; archived instead. */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = ['user_id', 'workspace_id', 'contact_id', 'name', 'rate', 'country', 'vat_number', 'street', 'postal_code', 'city', 'email', 'archived_at'];

    protected function casts(): array
    {
        return ['rate' => 'integer', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> the member who added the client */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Contact, $this> the person behind the client, when linked */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }
}
