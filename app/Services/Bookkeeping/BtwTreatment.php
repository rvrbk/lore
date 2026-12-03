<?php

namespace App\Services\Bookkeeping;

/** How BTW works for a sale or purchase, and therefore which boxes of the return it lands in. */
enum BtwTreatment: string
{
    case SaleNlHigh = 'sale_nl_21';
    case SaleNlLow = 'sale_nl_9';
    case SaleNlZero = 'sale_nl_zero';
    case SaleEuBusiness = 'sale_eu_business';
    case SaleOutsideEuGoods = 'sale_export_goods';
    case SaleUntaxed = 'sale_untaxed';
    case SaleOss = 'sale_oss';
    case PurchaseNl = 'purchase_nl';
    case PurchaseNlReverse = 'purchase_nl_reverse';
    case PurchaseNonEuReverse = 'purchase_non_eu';
    case PurchaseEuReverse = 'purchase_eu';
    case PurchaseNone = 'purchase_none';

    public function label(): string
    {
        return match ($this) {
            self::SaleNlHigh => 'Dutch BTW 21%',
            self::SaleNlLow => 'Dutch BTW 9%',
            self::SaleNlZero => 'Netherlands, 0% or BTW reverse charged',
            self::SaleEuBusiness => 'Business in another EU country (reverse charged)',
            self::SaleOutsideEuGoods => 'Goods exported outside the EU',
            self::SaleUntaxed => 'Service/software outside the EU, no Dutch BTW',
            self::SaleOss => 'EU individual, their country’s BTW (one-stop shop)',
            self::PurchaseNl => 'Dutch supplier, BTW on the invoice',
            self::PurchaseNlReverse => 'Dutch supplier, BTW reverse charged to you',
            self::PurchaseNonEuReverse => 'Supplier outside the EU, reverse charged',
            self::PurchaseEuReverse => 'Supplier in another EU country, reverse charged',
            self::PurchaseNone => 'No BTW',
        };
    }

    public function isSale(): bool
    {
        return str_starts_with($this->value, 'sale_');
    }

    /** What the entry form calculates with: a percentage, "field" for the rate typed or chosen there, or 0. */
    public function formRate(): string
    {
        return match ($this) {
            self::SaleNlHigh => '21',
            self::SaleNlLow => '9',
            self::SaleOss, self::PurchaseNl, self::PurchaseNlReverse, self::PurchaseNonEuReverse, self::PurchaseEuReverse => 'field',
            default => '0',
        };
    }

    /** The box the turnover (and, where there is any, the BTW owed on it) is counted in. */
    public function box(): ?string
    {
        return match ($this) {
            self::SaleNlHigh => '1a',
            self::SaleNlLow => '1b',
            self::SaleNlZero => '1e',
            self::SaleEuBusiness => '3b',
            self::SaleOutsideEuGoods => '3a',
            self::SaleOss => 'OSS',
            self::PurchaseNlReverse => '2a',
            self::PurchaseNonEuReverse => '4a',
            self::PurchaseEuReverse => '4b',
            self::SaleUntaxed, self::PurchaseNl, self::PurchaseNone => null,
        };
    }

    public function isReverseCharge(): bool
    {
        return in_array($this, [self::PurchaseNlReverse, self::PurchaseNonEuReverse, self::PurchaseEuReverse], true);
    }

    /** @return list<self> */
    public static function sales(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => $case->isSale()));
    }

    /** @return list<self> */
    public static function purchases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => ! $case->isSale()));
    }
}
