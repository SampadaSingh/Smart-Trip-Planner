<?php

namespace Tests\Support;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TransportRate;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PlanningCatalogFixture
{
    public const EVIDENCE = 'Synthetic test evidence only; not real operational travel data.';

    public static function guard(): void
    {
        $driver = DB::getDriverName();
        $database = str_replace('\\', '/', (string) config('database.connections.'.config('database.default').'.database'));
        $temporaryRoot = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/').'/trip-planning-browser-';
        $isolated = $driver === 'sqlite' && ($database === ':memory:' || (str_starts_with($database, $temporaryRoot) && str_ends_with($database, '/planning-fixture.sqlite')));
        if ($driver === 'mysql') {
            $isolated = (bool) preg_match('/^smart_trip_planner_planning_test_[a-f0-9]{12}$/D', DB::scalar('SELECT DATABASE()'));
        }
        if (! app()->environment('testing') || ! $isolated) {
            throw new RuntimeException('Planning fixtures are restricted to isolated testing databases.');
        }
    }

    public static function attraction(string $slug = 'fixture-museum'): Attraction
    {
        self::guard();
        $destination = Destination::firstOrCreate(['slug' => 'fixture-planning-city'], ['name' => 'Fixture Planning City (synthetic)', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $category = AttractionCategory::firstOrCreate(['slug' => 'fixture-sights'], ['name' => 'Fixture sights', 'is_active' => true]);
        $tag = InterestTag::firstOrCreate(['slug' => 'fixture-culture'], ['name' => 'Fixture culture', 'is_active' => true]);
        $place = Attraction::create([
            'name' => ucwords(str_replace('-', ' ', $slug)).' (synthetic)', 'slug' => $slug,
            'place_type' => 'attraction', 'destination_id' => $destination->id, 'category_id' => $category->id,
            'is_active' => true, 'verification_status' => 'verified', 'last_verified_at' => today(),
            'latitude' => 27.7, 'longitude' => 85.3, 'coordinate_source' => 'administrator',
            'coordinate_notes' => self::EVIDENCE, 'coordinates_verified_at' => today(),
            'description' => self::EVIDENCE, 'estimated_visit_minutes' => 60, 'duration_source_notes' => self::EVIDENCE,
            'entrance_fee' => '100.00', 'fee_currency' => 'NPR', 'fee_basis' => 'per_person', 'fee_source_notes' => self::EVIDENCE,
            'accessibility_notes' => self::EVIDENCE, 'hours_status' => 'reviewed', 'hours_timezone' => 'Asia/Kathmandu',
            'hours_source_notes' => self::EVIDENCE, 'hours_verified_at' => today(), 'opening_hours' => 'Raw fixture text; retained separately',
        ]);
        $place->tags()->attach($tag->id, ['weight' => '0.7500']);
        foreach (range(0, 6) as $day) {
            $place->weeklyHours()->create(['day_of_week' => $day, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        }

        return $place->fresh();
    }

    public static function dataset(): array
    {
        $places = collect(['fixture-museum', 'fixture-garden', 'fixture-viewpoint'])->map(fn ($slug) => self::attraction($slug));
        $mode = TransportMode::create(['name' => 'Fixture road driving', 'mode_code' => 'fixture-driving', 'routing_profile' => 'driving', 'is_active' => true, 'description' => self::EVIDENCE]);
        $rate = TransportRate::create(['transport_mode_id' => $mode->id, 'destination_id' => $places[0]->destination_id, 'rate_method' => 'fixed', 'base_fare' => '100.00', 'rate_per_km' => '0', 'currency' => 'NPR', 'fare_basis' => 'per_vehicle', 'effective_from' => today(), 'source_notes' => self::EVIDENCE, 'verified_at' => today(), 'is_active' => true]);

        return ['destination' => $places[0]->destination, 'places' => $places, 'mode' => $mode, 'rate' => $rate];
    }
}
