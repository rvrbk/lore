<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone hours are worked for. Never deleted, so old hours keep their name; archived instead. */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use BelongsToUser, HasFactory;

    protected $fillable = ['user_id', 'name', 'rate', 'country', 'vat_number', 'street', 'postal_code', 'city', 'email', 'archived_at'];

    protected function casts(): array
    {
        return ['rate' => 'integer', 'archived_at' => 'datetime'];
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }
}
