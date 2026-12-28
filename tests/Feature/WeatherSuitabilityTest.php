<?php

namespace Tests\Feature;

use App\Services\Weather\WeatherSuitability;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherSuitabilityTest extends TestCase
{
    public function test_ratings_follow_rain_temperature_fog_and_shelter(): void
    {
        $weather = new WeatherSuitability;
        $clear = ['code' => 1, 'max' => 20.0, 'min' => 9.0, 'rain' => 10, 'amount' => 0.0];

        $this->assertSame('sun', $weather->rate($clear, indoor: true)['icon']);
        $this->assertSame('rain', $weather->rate(['code' => 63, 'rain' => 80] + $clear)['icon']);
        $this->assertSame('good', $weather->rate($clear)['level']);
        $this->assertSame('fair', $weather->rate(['rain' => 40] + $clear)['level']);
        $this->assertSame('poor', $weather->rate(['code' => 95] + $clear)['level']);
        $this->assertSame('poor', $weather->rate(['code' => 73] + $clear)['level']);
        $this->assertSame('good', $weather->rate(['code' => 45] + $clear)['level']);
        $this->assertSame('fair', $weather->rate(['code' => 45] + $clear, viewpoint: true)['level']);
        $this->assertSame('good', $weather->rate(['rain' => 60] + $clear, indoor: true)['level']);
    }

    public function test_forecast_is_cached_and_a_failure_shows_nothing(): void
    {
        config(['services.open_meteo.enabled' => true]);
        Http::fake(['*latitude=27.72*' => Http::response(['daily' => [
            'time' => ['2026-12-28'], 'weather_code' => [1], 'temperature_2m_max' => [19], 'temperature_2m_min' => [7],
            'precipitation_probability_max' => [5], 'precipitation_sum' => [0],
        ]]), '*' => Http::response([], 500)]);
        $weather = new WeatherSuitability;

        $this->assertSame(19.0, $weather->forecast(27.7172, 85.3240)['2026-12-28']['max']);
        $weather->forecast(27.7172, 85.3240);
        Http::assertSentCount(1);
        $this->assertSame([], $weather->forecast(28.2096, 83.9856));
    }
}
