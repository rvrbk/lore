<?php

namespace App\Services\Bookkeeping;

use InvalidArgumentException;

/** Amounts are whole euro cents; these turn typed text into cents and back, without floating point. */
class Money
{
    /**
     * Accepts "12", "12,50", "12.50" and "1.500,00". Anything that could be read two ways (such as "1.500") is refused.
     */
    public static function parse(string $input): int
    {
        $text = preg_replace('/[\s€\x{00A0}]/u', '', $input);

        if (preg_match('/^(\d{1,3}(?:\.\d{3})+),(\d{1,2})$/', $text, $matches) === 1) {
            [$euros, $cents] = [str_replace('.', '', $matches[1]), $matches[2]];
        } elseif (preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $text, $matches) === 1) {
            [$euros, $cents] = [$matches[1], $matches[2] ?? ''];
        } else {
            throw new InvalidArgumentException('Write the amount like 1500,00 or 1.500,00.');
        }

        if (strlen($euros) > 11) {
            throw new InvalidArgumentException('That amount is too large.');
        }

        return (int) $euros * 100 + (int) str_pad($cents, 2, '0');
    }

    /** The English way, for invoices in dollars: "1,234.56". */
    public static function formatEnglish(int $cents): string
    {
        return strtr(self::format($cents), ',.', '.,');
    }

    public static function format(int $cents): string
    {
        return ($cents < 0 ? '-' : '').number_format(intdiv(abs($cents), 100), 0, ',', '.').','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
