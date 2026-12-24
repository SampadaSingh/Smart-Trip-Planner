<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Converts prices for display using Nepal Rastra Bank's published daily rates.
 * Saved prices are never changed. Without rates, prices stay in their own currency.
 */
class CurrencyConverter
{
    private ?array $rates = null;

    /** @return array{date: string, npr: array<string, float>}|null NPR value of one unit of each currency. */
    public function rates(): ?array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }
        if ($fresh = Cache::get('fx:nrb')) {
            return $this->rates = $fresh;
        }
        // After a failed request, wait before asking again.
        if (! Cache::has('fx:nrb:failed')) {
            try {
                $days = Http::timeout(6)->acceptJson()->get(config('services.nrb_forex.url'), [
                    'page' => 1, 'per_page' => 100, 'from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString(),
                ])->throw()->json('data.payload');
                $latest = collect($days)->sortBy('date')->last();
                $npr = ['NPR' => 1.0];
                foreach ($latest['rates'] ?? [] as $rate) {
                    $value = ((float) $rate['buy'] + (float) $rate['sell']) / 2 / max(1, (int) $rate['currency']['unit']);
                    if ($value > 0) {
                        $npr[$rate['currency']['iso3']] = $value;
                    }
                }
                if (isset($npr['USD'])) {
                    $this->rates = ['date' => $latest['date'], 'npr' => $npr];
                    Cache::put('fx:nrb', $this->rates, now()->addHours(12));
                    Cache::forever('fx:nrb:last', $this->rates);

                    return $this->rates;
                }
            } catch (Throwable $error) {
                report($error);
            }
            Cache::put('fx:nrb:failed', true, now()->addMinutes(10));
        }

        return $this->rates = Cache::get('fx:nrb:last');
    }

    public function convert(float $amount, string $from, string $to): ?float
    {
        if ($from === $to) {
            return $amount;
        }
        $npr = $this->rates()['npr'] ?? [];

        return isset($npr[$from], $npr[$to]) ? $amount * $npr[$from] / $npr[$to] : null;
    }
}
