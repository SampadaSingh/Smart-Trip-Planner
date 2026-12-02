<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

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
