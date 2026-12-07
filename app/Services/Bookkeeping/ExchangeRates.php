<?php

namespace App\Services\Bookkeeping;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/** European Central Bank reference rates, read from the Frankfurter API. Only a date and a currency are sent. */
class ExchangeRates
{
    /**
     * The latest rate published on or before the date; a future date gets today's.
     *
     * @return array{rate: int, date: string} millionths of the currency per euro, and the day the rate is of
     */
    public function onOrBefore(string $currency, Carbon $date): array
    {
        $day = $date->min(today())->toDateString();
        $key = "exchange-rate:{$currency}:{$day}";

        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = Http::timeout(8)->acceptJson()
                ->get(config('bookkeeping.exchange_rate_url').'/'.$day, ['base' => 'EUR', 'symbols' => $currency])
                ->throw()->json();
            $found = ['rate' => (int) round(($response['rates'][$currency] ?? 0) * 1_000_000), 'date' => (string) ($response['date'] ?? '')];
        } catch (Throwable $exception) {
            report($exception);
            $found = ['rate' => 0, 'date' => ''];
        }

        if ($found['rate'] < 1 || $found['date'] === '') {
            throw ValidationException::withMessages(['currency' => "Could not get the {$currency} exchange rate. Try again later, or invoice in EUR."]);
        }

        // Today's rate appears in the afternoon, so it is only kept for an hour.
        Cache::put($key, $found, $day === today()->toDateString() ? now()->addHour() : now()->addMonth());

        return $found;
    }
}
