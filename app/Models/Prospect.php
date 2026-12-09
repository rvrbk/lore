<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A company that might become a client of verbeek.ug. Becomes a Client only when it says yes. */
class Prospect extends Model
{
    /** @use HasFactory<ProspectFactory> */
    use BelongsToUser, HasFactory;

    public const STATUSES = [
        'new' => 'New',
        'qualified' => 'Qualified',
        'contacted' => 'Contacted',
        'replied' => 'Replied',
        'won' => 'Won',
        'lost' => 'Lost',
        'dismissed' => 'Dismissed',
    ];

    /** The verbeek.ug solutions a prospect can be matched with. */
    public const SOLUTIONS = ['mobile-money', 'records-software', 'whatsapp-sms', 'process-monitoring', 'digital-business-card'];

    protected $fillable = [
        'user_id', 'client_id', 'name', 'website', 'domain', 'country', 'city', 'industry', 'contact_name', 'contact_role', 'contact_email',
        'source', 'source_url', 'summary', 'fit_score', 'fit_reasons', 'solution', 'suggested_angle', 'outreach_subject', 'outreach_draft', 'status', 'notes', 'last_contacted_at',
    ];

    protected $attributes = ['status' => 'new', 'source' => 'manual'];

    protected function casts(): array
    {
        return ['fit_score' => 'integer', 'fit_reasons' => 'array', 'last_contacted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Prospect $prospect): void {
            if ($prospect->isDirty('website') || ($prospect->domain === null && $prospect->website !== null)) {
                $prospect->domain = self::domainOf($prospect->website);
            }
        });
    }

    /** The bare host of a web address, without scheme, www or path: how the same company is recognised twice. */
    public static function domainOf(?string $website): ?string
    {
        if (blank($website)) {
            return null;
        }

        $host = parse_url(Str::contains($website, '://') ? $website : 'https://'.$website, PHP_URL_HOST);

        return $host ? Str::lower(Str::after($host, 'www.')) : null;
    }

    /** A web address that is safe to put in a link: always http(s), whatever was typed or found. */
    public static function linkTo(?string $address): ?string
    {
        if (blank($address)) {
            return null;
        }

        $address = trim($address);

        return preg_match('#^https?://#i', $address) ? $address : 'https://'.$address;
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
