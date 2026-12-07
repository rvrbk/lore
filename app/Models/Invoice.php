<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Services\Bookkeeping\BtwTreatment;
use App\Services\Bookkeeping\Money;
use App\Support\PdfStyle;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A sales invoice. It is a draft until issued; then it has a number, is booked as income and never changes again.
 * A mistake is corrected with a credit note: a second invoice that points at the first and counts negative.
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToUser, HasFactory;

    public const CURRENCIES = ['EUR' => 'Euros (EUR)', 'USD' => 'US dollars (USD)'];

    /** Where people pay in euros: the eurozone, plus the places outside it that use the euro. */
    private const EURO_COUNTRIES = [
        'AT', 'BE', 'BG', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PT', 'SI', 'SK',
        'AD', 'MC', 'ME', 'SM', 'VA', 'XK',
        'AX', 'BL', 'GF', 'GP', 'MF', 'MQ', 'PM', 'RE', 'TF', 'YT',
    ];

    protected $fillable = [
        'user_id', 'client_id', 'brand', 'number', 'date', 'supplied_on', 'due_on', 'treatment', 'reverse_charged', 'supply', 'foreign_rate',
        'category', 'reference', 'notes', 'lines', 'currency', 'exchange_rate', 'exchange_rate_date', 'seller', 'buyer', 'issued_at', 'journal_entry_id', 'credits_id', 'hours_until', 'hours_fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'brand' => PdfStyle::class,
            'date' => 'date',
            'supplied_on' => 'date',
            'due_on' => 'date',
            'hours_until' => 'date',
            'issued_at' => 'datetime',
            'reverse_charged' => 'boolean',
            'foreign_rate' => 'integer',
            'lines' => 'array',
            'exchange_rate' => 'integer',
            'exchange_rate_date' => 'date',
            'seller' => 'array',
            'buyer' => 'array',
        ];
    }

    protected $attributes = ['currency' => 'EUR'];

    /** Clients in countries without the euro are invoiced in dollars unless another currency is chosen. */
    public static function defaultCurrency(?string $country): string
    {
        return blank($country) || in_array($country, self::EURO_COUNTRIES, true) ? 'EUR' : 'USD';
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function credits(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credits_id');
    }

    /** @return HasOne<Invoice, $this> */
    public function creditNote(): HasOne
    {
        return $this->hasOne(self::class, 'credits_id');
    }

    public function isDraft(): bool
    {
        return $this->issued_at === null;
    }

    public function isCreditNote(): bool
    {
        return $this->credits_id !== null;
    }

    public function isPaid(): bool
    {
        return ! $this->isCreditNote() && $this->journalEntry !== null && $this->journalEntry->settlements()->doesntHave('reversal')->exists();
    }

    public function status(): string
    {
        return match (true) {
            $this->isDraft() => 'Draft',
            $this->isCreditNote() => 'Credit note',
            $this->creditNote !== null => 'Credited',
            $this->isPaid() => 'Paid',
            $this->due_on->lt(today()) => 'Overdue',
            default => 'Open',
        };
    }

    /**
     * Cents for one line: quantity is in hundredths, the price in cents; half a cent rounds up.
     *
     * @param  array{quantity: int, unit_price: int}  $line
     */
    public static function lineAmount(array $line): int
    {
        return intdiv($line['quantity'] * $line['unit_price'] + 50, 100);
    }

    /** The BTW rate in hundredths of a percent. */
    public function vatRate(): int
    {
        return match (BtwTreatment::from($this->treatment)) {
            BtwTreatment::SaleNlHigh => 2100,
            BtwTreatment::SaleNlLow => 900,
            BtwTreatment::SaleOss => (int) $this->foreign_rate,
            default => 0,
        };
    }

    /** Cents excluding BTW. A credit note stores the same lines as its invoice; sign() makes it negative. */
    public function net(): int
    {
        return array_sum(array_map(self::lineAmount(...), $this->lines));
    }

    public function vat(): int
    {
        return intdiv($this->net() * $this->vatRate() + 5000, 10000);
    }

    public function sign(): int
    {
        return $this->isCreditNote() ? -1 : 1;
    }

    public function total(): int
    {
        return $this->sign() * ($this->net() + $this->vat());
    }

    /*
     * Lines, net() and vat() are euros: that is what gets booked. The billed*() amounts are what the client reads,
     * in the invoice's currency. Each price is converted first, so the printed lines add up.
     */

    public function isForeignCurrency(): bool
    {
        return $this->currency !== 'EUR';
    }

    /** @return list<array{description: string, quantity: int, unit_price: int}> */
    public function billedLines(): array
    {
        if (! $this->isForeignCurrency()) {
            return $this->lines;
        }

        return array_map(fn (array $line): array => [
            ...$line,
            'unit_price' => intdiv($line['unit_price'] * $this->exchange_rate + 500_000, 1_000_000),
        ], $this->lines);
    }

    public function billedNet(): int
    {
        return array_sum(array_map(self::lineAmount(...), $this->billedLines()));
    }

    public function billedVat(): int
    {
        return intdiv($this->billedNet() * $this->vatRate() + 5000, 10000);
    }

    public function billedTotal(): int
    {
        return $this->sign() * ($this->billedNet() + $this->billedVat());
    }

    /** An amount in the invoice's currency, as the invoice writes it. */
    public function billedAmount(int $cents): string
    {
        return $this->isForeignCurrency() ? 'US$ '.Money::formatEnglish($cents) : '€ '.Money::format($cents);
    }

    /** "1.0801", the invoice currency per euro. */
    public function exchangeRateText(): ?string
    {
        return $this->exchange_rate === null ? null : number_format($this->exchange_rate / 1_000_000, 4, '.', '');
    }

    /** The sentence the law asks for when no BTW is charged. */
    public function vatNote(): ?string
    {
        return match (BtwTreatment::from($this->treatment)) {
            BtwTreatment::SaleEuBusiness => 'VAT reverse charged (btw verlegd), article 196 of EU VAT Directive 2006/112/EC.',
            BtwTreatment::SaleNlZero => $this->reverse_charged ? 'VAT reverse charged (btw verlegd).' : '0% VAT.',
            BtwTreatment::SaleOutsideEuGoods => 'Export outside the EU, 0% VAT.',
            BtwTreatment::SaleUntaxed => 'No Dutch VAT: the place of supply is outside the EU.',
            default => null,
        };
    }

    /** Whether the client's BTW number must be on the invoice. */
    public function needsClientVatNumber(): bool
    {
        return $this->treatment === BtwTreatment::SaleEuBusiness->value
            || ($this->treatment === BtwTreatment::SaleNlZero->value && $this->reverse_charged);
    }
}
