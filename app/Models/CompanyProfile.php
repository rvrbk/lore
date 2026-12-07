<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Database\Factories\CompanyProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The user's own business details, one per user, kept for pasting into forms and invoices. */
class CompanyProfile extends Model
{
    /** @use HasFactory<CompanyProfileFactory> */
    use BelongsToUser, HasFactory;

    /** @var array<string, array<string, string>> the fields and their labels, grouped as the page shows them */
    public const SECTIONS = [
        'Business' => [
            'trade_name' => 'Trade name',
            'legal_name' => 'Legal name',
            'legal_form' => 'Legal form',
        ],
        'Registration and tax' => [
            'kvk_number' => 'KVK number',
            'establishment_number' => 'Establishment number (vestigingsnummer)',
            'btw_id' => 'BTW-id (VAT number)',
            'ob_number' => 'OB number',
        ],
        'Address' => [
            'street' => 'Street and number',
            'postal_code' => 'Postal code',
            'city' => 'City',
            'country' => 'Country',
        ],
        'Contact' => [
            'email' => 'Email',
            'phone' => 'Phone',
            'website' => 'Website',
        ],
        'Bank' => [
            'account_holder' => 'Account holder',
            'iban' => 'IBAN',
            'bic' => 'BIC',
        ],
    ];

    /** @var array<string, string> */
    public const HINTS = [
        'btw_id' => 'Give this one to suppliers and clients.',
        'ob_number' => 'Only for the Belastingdienst. It contains your BSN, so it is stored encrypted and never sent over MCP.',
    ];

    /** @var list<string> identifiers stored without spaces and dots, in capitals */
    private const IDENTIFIERS = ['kvk_number', 'establishment_number', 'btw_id', 'ob_number', 'iban', 'bic'];

    protected $fillable = [
        'user_id', 'trade_name', 'legal_name', 'legal_form', 'kvk_number', 'establishment_number', 'btw_id', 'ob_number',
        'street', 'postal_code', 'city', 'country', 'email', 'phone', 'website', 'account_holder', 'iban', 'bic', 'notes',
    ];

    protected $hidden = ['ob_number'];

    protected function casts(): array
    {
        return ['ob_number' => 'encrypted'];
    }

    public static function for(User $user): self
    {
        return self::firstOrNew(['user_id' => $user->id]);
    }

    /**
     * Identifiers as they are stored, however they were typed. Run before validating.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        foreach (array_intersect(self::IDENTIFIERS, array_keys($input)) as $field) {
            if (is_string($input[$field])) {
                $input[$field] = strtoupper((string) preg_replace('/[\s.\-]+/', '', $input[$field])) ?: null;
            }
        }

        return $input;
    }

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        $text = ['sometimes', 'nullable', 'string', 'max:200'];

        return [
            'trade_name' => $text,
            'legal_name' => $text,
            'legal_form' => $text,
            'kvk_number' => ['sometimes', 'nullable', 'digits:8'],
            'establishment_number' => ['sometimes', 'nullable', 'digits:12'],
            'btw_id' => ['sometimes', 'nullable', 'regex:/^NL\d{9}B\d{2}$/'],
            'ob_number' => ['sometimes', 'nullable', 'regex:/^\d{9}B\d{2}$/'],
            'street' => $text,
            'postal_code' => $text,
            'city' => $text,
            'country' => $text,
            'email' => ['sometimes', 'nullable', 'email', 'max:200'],
            'phone' => $text,
            'website' => $text,
            'account_holder' => $text,
            'iban' => ['sometimes', 'nullable', 'regex:/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/'],
            'bic' => ['sometimes', 'nullable', 'regex:/^[A-Z0-9]{8}([A-Z0-9]{3})?$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /** The postal address on separate lines, as an address field takes it. */
    public function address(): string
    {
        return implode("\n", array_filter([$this->street, trim("{$this->postal_code} {$this->city}"), $this->country]));
    }
}
