<?php

namespace Tests\Support;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class ItineraryFixture
{
    public static function catalog(): array
    {
        $data = PlanningCatalogFixture::dataset();
        $data['destination']->update(['latitude' => 27.71, 'longitude' => 85.31]);
        $data['rate']->update(['destination_id' => null, 'effective_from' => '2025-01-01']);
        $data['places'][1]->update(['latitude' => 27.72, 'longitude' => 85.32]);

        return $data;
    }

    public static function traveler(): User
    {
        PlanningCatalogFixture::guard();

        return User::factory()->create(['preferred_currency' => 'NPR']);
    }

    public static function draft(array $catalog, array $overrides = []): array
    {
        $date = Carbon::parse('2026-12-10')->toDateString();

        return array_replace([
            'title' => 'Reviewable road trip', 'trip_type' => 'city', 'start_date' => $date, 'end_date' => $date,
            'timezone' => 'Asia/Kathmandu', 'traveler_count' => 2, 'budget_amount' => '750.00', 'budget_currency' => 'NPR',
            'budget_flexibility' => 'strict', 'route_type' => 'return_to_start', 'daily_start_time' => '08:00',
            'daily_end_time' => '16:00', 'destination_ids' => [$catalog['destination']->id],
            'transport_mode_ids' => [$catalog['mode']->id], 'start_location_text' => 'Hotel entrance',
            'start_latitude' => '27.69', 'start_longitude' => '85.29',
        ], $overrides);
    }

    public static function stops(array $catalog): array
    {
        return [
            ['attraction_id' => $catalog['places'][0]->id, 'preference_type' => 'must_visit', 'is_selected' => true],
            ['attraction_id' => $catalog['places'][1]->id, 'preference_type' => 'preferred', 'is_selected' => true],
            ['attraction_id' => $catalog['places'][2]->id, 'preference_type' => 'excluded', 'is_selected' => false],
        ];
    }

    /** A destination with reviewed synthetic places about 500 m apart. */
    public static function destination(string $name, string $type, float $lat, float $lng, int $places, ?InterestTag $tag = null): Destination
    {
        $destination = Destination::create(['name' => $name, 'slug' => Str::slug($name), 'destination_type' => $type, 'country_code' => 'NP',
            'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        $category = AttractionCategory::firstOrCreate(['slug' => 'fixture-sights'], ['name' => 'Fixture sights', 'is_active' => true]);
        foreach (range(1, $places) as $i) {
            $place = Attraction::create([
                'name' => "{$name} sight {$i} (synthetic)", 'slug' => Str::slug($name).'-sight-'.$i, 'place_type' => 'attraction',
                'destination_id' => $destination->id, 'category_id' => $category->id, 'is_active' => true,
                'verification_status' => 'verified', 'last_verified_at' => today(),
                'latitude' => $lat + 0.004 * $i, 'longitude' => $lng + ($i % 2 ? 0.003 : -0.003) * $i, 'coordinate_source' => 'administrator',
                'coordinate_notes' => PlanningCatalogFixture::EVIDENCE, 'coordinates_verified_at' => today(),
                'description' => PlanningCatalogFixture::EVIDENCE, 'estimated_visit_minutes' => 60, 'duration_source_notes' => PlanningCatalogFixture::EVIDENCE,
                'entrance_fee' => '100.00', 'fee_currency' => 'NPR', 'fee_basis' => 'per_person', 'fee_source_notes' => PlanningCatalogFixture::EVIDENCE,
                'accessibility_notes' => PlanningCatalogFixture::EVIDENCE, 'hours_status' => 'reviewed', 'hours_timezone' => 'Asia/Kathmandu',
                'hours_source_notes' => PlanningCatalogFixture::EVIDENCE, 'hours_verified_at' => today(), 'quality_score' => 90 - $i,
            ]);
            if ($tag) {
                $place->tags()->attach($tag->id, ['weight' => '0.9000']);
            }
            foreach (range(0, 6) as $day) {
                $place->weeklyHours()->create(['day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
            }
        }

        return $destination;
    }

    public static function matrix(int $size, bool $unreachable = false): array
    {
        $meters = $seconds = [];
        for ($from = 0; $from < $size; $from++) {
            for ($to = 0; $to < $size; $to++) {
                $meters[$from][$to] = $from === $to ? 0 : ($unreachable ? null : 1000 + $from * 100 + $to);
                $seconds[$from][$to] = $from === $to ? 0 : ($unreachable ? null : 300 + $from * 20 + $to);
            }
        }

        return ['code' => 'Ok', 'distances' => $meters, 'durations' => $seconds];
    }
}
