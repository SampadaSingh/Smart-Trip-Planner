<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Open-Meteo daily forecast, rated for sightseeing. Display only: it never changes a saved plan,
 * and a missing forecast says nothing about the weather.
 */
class WeatherSuitability
{
    /** @return array<string, array{code: int, max: float, min: float, rain: int, amount: float}> Keyed by date; empty when unavailable. */
    public function forecast(float $latitude, float $longitude): array
    {
        if (! config('services.open_meteo.enabled')) {
            return [];
        }
        // About a kilometre of rounding lets nearby places share one request.
        $query = ['latitude' => round($latitude, 2), 'longitude' => round($longitude, 2)];
        $key = 'weather:'.implode(',', $query);
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }
        if (Cache::has('weather:failed')) {
            return [];
        }
        try {
            $daily = Http::timeout(4)->acceptJson()->get(config('services.open_meteo.url'), $query + [
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,precipitation_sum',
                'timezone' => 'Asia/Kathmandu', 'forecast_days' => 16,
            ])->throw()->json('daily');
            $days = [];
            foreach ($daily['time'] ?? [] as $i => $date) {
                if (isset($daily['weather_code'][$i], $daily['temperature_2m_max'][$i], $daily['temperature_2m_min'][$i])) {
                    $days[$date] = [
                        'code' => (int) $daily['weather_code'][$i],
                        'max' => (float) $daily['temperature_2m_max'][$i],
                        'min' => (float) $daily['temperature_2m_min'][$i],
                        'rain' => (int) ($daily['precipitation_probability_max'][$i] ?? 0),
                        'amount' => (float) ($daily['precipitation_sum'][$i] ?? 0),
                    ];
                }
            }
            Cache::put($key, $days, now()->addHours(3));

            return $days;
        } catch (Throwable $error) {
            report($error);
            Cache::put('weather:failed', true, now()->addMinutes(10));

            return [];
        }
    }

    /**
     * @param  array{code: int, max: float, min: float, rain: int, amount: float}  $day
     * @return array{icon: string, level: string, label: string, reason: string, summary: string, shelter: bool}
     */
    public function rate(array $day, bool $indoor = false, bool $viewpoint = false): array
    {
        ['code' => $code, 'max' => $max, 'min' => $min, 'rain' => $chance, 'amount' => $amount] = $day;
        $snow = in_array($code, [71, 73, 75, 77, 85, 86], true);
        [$level, $reason] = match (true) {
            $code >= 95 => ['poor', 'Thunderstorms expected'],
            $snow => ['poor', 'Snow expected'],
            $amount >= 15 || ($chance >= 70 && $code >= 61) => ['poor', 'Heavy rain likely'],
            $max >= 38 => ['poor', 'Very hot'],
            $max <= 3 => ['poor', 'Freezing all day'],
            $chance >= 40 || ($code >= 61 && $code <= 82 && ($chance >= 20 || $amount >= 1)) => ['fair', 'Rain possible'],
            $max >= 33 => ['fair', 'Hot around midday'],
            $min <= 3 || $max <= 10 => ['fair', 'Cold, take warm layers'],
            $viewpoint && in_array($code, [45, 48], true) => ['fair', 'Fog may hide the view'],
            default => ['good', 'Comfortable for sightseeing'],
        };
        $shelter = $level !== 'good' && $reason !== 'Fog may hide the view';
        if ($indoor) {
            [$level, $reason, $shelter] = $level === 'poor'
                ? ['fair', 'Indoors, but '.lcfirst($reason).' may affect travel', false]
                : ['good', 'Indoors, so the weather matters little', false];
        }

        return [
            // The sky itself, so it stays the same for an indoor place.
            'icon' => match (true) {
                $code >= 95 => 'storm',
                $snow => 'snow',
                $code >= 51 && ($chance >= 20 || $amount >= 1) => 'rain',
                in_array($code, [45, 48], true) => 'fog',
                $code <= 1 => 'sun',
                default => 'cloud',
            },
            'level' => $level,
            'label' => ['good' => 'Suitable', 'fair' => 'Fair', 'poor' => 'Not suitable'][$level],
            'reason' => $reason,
            'summary' => sprintf('%d° / %d°C · %d%% rain', round($max), round($min), $chance),
            'shelter' => $shelter,
        ];
    }
}
