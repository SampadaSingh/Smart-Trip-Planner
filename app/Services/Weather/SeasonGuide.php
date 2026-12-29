<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Which months usually suit a visit, from five years of Open-Meteo history at the place's own
 * coordinates. Typical weather, not a forecast; nothing is shown when the history is unavailable.
 */
class SeasonGuide
{
    /** @return array<int, array{max: float, min: float, wet: float}> Keyed by month 1–12; empty when unavailable. */
    public function months(float $latitude, float $longitude): array
    {
        if (! config('services.open_meteo.enabled')) {
            return [];
        }
        // Climate changes little within about ten kilometres, so nearby places share one request.
        $query = ['latitude' => round($latitude, 1), 'longitude' => round($longitude, 1)];
        $key = 'climate:'.implode(',', $query);
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }
        if (Cache::has('climate:failed')) {
            return [];
        }
        try {
            $daily = Http::timeout(8)->acceptJson()->get(config('services.open_meteo.archive_url'), $query + [
                'start_date' => '2021-01-01', 'end_date' => '2025-12-31',
                'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_sum',
                'timezone' => 'Asia/Kathmandu',
            ])->throw()->json('daily');
            $totals = [];
            foreach ($daily['time'] ?? [] as $i => $date) {
                if (! isset($daily['temperature_2m_max'][$i], $daily['temperature_2m_min'][$i], $daily['precipitation_sum'][$i])) {
                    continue;
                }
                $month = (int) substr($date, 5, 2);
                $totals[$month] ??= ['days' => 0, 'max' => 0, 'min' => 0, 'wet' => 0];
                $totals[$month]['days']++;
                $totals[$month]['max'] += $daily['temperature_2m_max'][$i];
                $totals[$month]['min'] += $daily['temperature_2m_min'][$i];
                $totals[$month]['wet'] += $daily['precipitation_sum'][$i] >= 5 ? 1 : 0;
            }
            if (count($totals) !== 12) {
                return [];
            }
            ksort($totals);
            $months = array_map(fn (array $sum) => [
                'max' => round($sum['max'] / $sum['days'], 1),
                'min' => round($sum['min'] / $sum['days'], 1),
                // Days with at least 5 mm of rain in an average year of this month.
                'wet' => round($sum['wet'] / 5, 1),
            ], $totals);
            Cache::put($key, $months, now()->addDays(90));

            return $months;
        } catch (Throwable $error) {
            report($error);
            Cache::put('climate:failed', true, now()->addMinutes(10));

            return [];
        }
    }

    /**
     * @param  array{max: float, min: float, wet: float}  $month
     * @return array{level: string, label: string, reason: string}
     */
    public function rate(array $month): array
    {
        ['max' => $max, 'min' => $min, 'wet' => $wet] = $month;
        [$level, $reason] = match (true) {
            $wet >= 15 => ['poor', 'Monsoon rain on most days'],
            $max >= 36 => ['poor', 'Very hot'],
            $max <= 5 => ['poor', 'Freezing'],
            $wet >= 8 => ['fair', 'Frequent rain'],
            $max >= 32 => ['fair', 'Hot around midday'],
            $min <= 2 || $max <= 12 => ['fair', 'Cold'],
            default => ['good', 'Comfortable and mostly dry'],
        };

        return ['level' => $level, 'label' => ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Not suitable'][$level], 'reason' => $reason];
    }

    /**
     * Season advice for one place. What the place is decides how much the weather matters: temples,
     * museums and old squares can be visited all year, a waterfall is fullest after the monsoon rain,
     * and open-air places follow the local weather.
     *
     * @return array{best: string, note: string, poor: array<int, string>}|array{} Empty when the weather is needed but unavailable.
     */
    public function summary(float $latitude, float $longitude, string $name = '', string $category = '', bool $indoor = false, string $town = ''): array
    {
        if (preg_match('/\bfalls\b|waterfall|jharana/i', $name)) {
            return ['best' => 'Jun–Oct', 'note' => 'when the falls are fullest', 'poor' => []];
        }
        // Villages and bridges on the Annapurna trails are walking destinations, not town heritage.
        $onTrail = in_array($town, ['Ghandruk', 'Chhomrong', 'Purano Ghandruk'], true) && $category === 'Heritage';
        if ($indoor || (! $onTrail && preg_match('/museum|gallery|temple|worship|religio|monastery|stupa|heritage|monument|historic/i', $category))) {
            return ['best' => 'All year', 'note' => '', 'poor' => []];
        }
        $ratings = array_map(fn (array $month) => $this->rate($month), $this->months($latitude, $longitude));
        if (! $ratings) {
            return [];
        }

        return [
            'best' => $this->ranges(array_keys(array_filter($ratings, fn (array $rating) => $rating['level'] === 'good'))),
            'note' => match (true) {
                (bool) preg_match('/view/i', $category) => 'for clear mountain views',
                (bool) preg_match('/lake/i', $category) => 'for dry days by the water',
                (bool) preg_match('/cave/i', $category) => 'when paths and steps are drier',
                default => 'for dry, comfortable weather',
            },
            'poor' => array_map(fn (array $rating) => $rating['reason'], array_filter($ratings, fn (array $rating) => $rating['level'] === 'poor')),
        ];
    }

    /** @param list<int> $months */
    public function ranges(array $months): string
    {
        if (! $months) {
            return '';
        }
        if (count($months) === 12) {
            return 'All year';
        }
        $names = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        // A range starts after a gap and may run from December into January.
        $ranges = [];
        foreach ($months as $start) {
            if (in_array($start === 1 ? 12 : $start - 1, $months, true)) {
                continue;
            }
            $end = $start;
            while (in_array($end % 12 + 1, $months, true)) {
                $end = $end % 12 + 1;
            }
            $ranges[] = $start === $end ? $names[$start] : "{$names[$start]}–{$names[$end]}";
        }

        return implode(', ', $ranges);
    }
}
