<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\ProspectProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** What the prospect search looks for, one per user: the services on offer, the ideal client and who to skip. */
class ProspectProfile extends Model
{
    /** @use HasFactory<ProspectProfileFactory> */
    use BelongsToUser, HasFactory;

    /** Used until the user writes their own: the verbeek.ug solutions. */
    public const DEFAULT_SERVICES = 'verbeek.ug builds business software: payments (mobile money, bank transfers, USSD banking, POS agents and wallets), records software, WhatsApp and SMS messaging, process monitoring and a digital business card (a QR code on a printed card that opens a page to save the contact, book a call or send a message).';

    protected $fillable = ['user_id', 'services', 'ideal_client', 'exclusions'];

    public function isComplete(): bool
    {
        return filled($this->ideal_client);
    }
}
