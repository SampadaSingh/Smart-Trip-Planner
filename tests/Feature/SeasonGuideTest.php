<?php

namespace Tests\Feature;

use App\Services\Weather\SeasonGuide;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SeasonGuideTest extends TestCase
{
    public function test_monsoon_months_are_not_suitable_and_dry_months_are_good(): void
    {
        $guide = new SeasonGuide;

        $this->assertSame('poor', $guide->rate(['max' => 29, 'min' => 20, 'wet' => 20])['level']);
        $this->assertSame('good', $guide->rate(['max' => 23, 'min' => 9, 'wet' => 1])['level']);
    }

    public function test_history_is_averaged_by_month_and_requested_once(): void
    {
        config(['services.open_meteo.enabled' => true]);
        $dates = array_map(fn (int $month) => sprintf('2021-%02d-01', $month), range(1, 12));
        Http::fake(['*' => Http::response(['daily' => [
            'time' => $dates, 'temperature_2m_max' => array_fill(0, 12, 22), 'temperature_2m_min' => array_fill(0, 12, 10),
            'precipitation_sum' => array_fill(0, 12, 6),
        ]])]);

        $months = (new SeasonGuide)->months(27.71, 85.29);
        (new SeasonGuide)->months(27.72, 85.31);

        $this->assertCount(12, $months);
        $this->assertSame(0.2, $months[1]['wet']);
        Http::assertSentCount(1);
    }

    public function test_nothing_is_reported_when_the_history_cannot_be_read(): void
    {
        config(['services.open_meteo.enabled' => true]);
        Http::fake(['*' => Http::response('', 500)]);

        $this->assertSame([], (new SeasonGuide)->months(28.2, 83.9));
    }

    public function test_the_map_panel_can_ask_about_a_place_inside_nepal(): void
    {
        config(['services.open_meteo.enabled' => false]);

        $this->getJson(route('api.season', ['latitude' => 27.7, 'longitude' => 85.3]))->assertOk()->assertExactJson(['data' => []]);
        $this->getJson(route('api.season', ['latitude' => 51.5, 'longitude' => 0]))->assertUnprocessable();
    }

    public function test_months_are_written_as_short_ranges(): void
    {
        $guide = new SeasonGuide;

        $this->assertSame('Oct–May', $guide->ranges([1, 2, 3, 4, 5, 10, 11, 12]));
        $this->assertSame('Mar–Apr, Oct', $guide->ranges([3, 4, 10]));
        $this->assertSame('All year', $guide->ranges(range(1, 12)));
    }

    public function test_the_kind_of_place_decides_how_much_the_weather_matters(): void
    {
        $guide = new SeasonGuide;

        $this->assertSame('All year', $guide->summary(27.7, 85.3, 'Swayambhunath', 'Temple')['best']);
        $this->assertSame('All year', $guide->summary(27.7, 85.3, 'Patan Museum', 'Museum')['best']);
        $this->assertSame('Jun–Oct', $guide->summary(28.2, 83.9, 'Davis Falls', 'Lake')['best']);
        // Open-air places need the weather history, which is switched off in tests.
        $this->assertSame([], $guide->summary(28.2, 83.9, 'Phewa Lake', 'Lake'));
    }
}
