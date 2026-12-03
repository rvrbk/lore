<?php

namespace App\Services\Hours;

use InvalidArgumentException;

/** Durations are whole minutes; these turn typed text into minutes and back. */
class Duration
{
    /** Accepts "1:30", "1,5", "1.5" and "2": more than nothing and at most a day. */
    public static function parse(string $input): int
    {
        $text = trim($input);

        if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $text, $matches) === 1) {
            $minutes = (int) $matches[1] * 60 + (int) $matches[2];
        } elseif (preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/', $text) === 1) {
            $minutes = (int) round((float) str_replace(',', '.', $text) * 60);
        } else {
            $minutes = 0;
        }

        if ($minutes < 1 || $minutes > 1440) {
            throw new InvalidArgumentException('Write the time like 1:30 or 1,5, up to 24 hours.');
        }

        return $minutes;
    }

    public static function format(int $minutes): string
    {
        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
