<?php

namespace Database\Seeders;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KathmanduPlanningSeeder extends Seeder
{
    private const REVIEWED_ON = '2026-12-02';

    private const GARDEN_CONTACT = 'https://gardenofdreams.org.np/contact/';

    private const TAXI_NOTICE = 'https://molet.bagamati.gov.np/content/60/notification-regarding-fare-determination-adjustment-of-public-vehicles/';

    public function run(PlanningReadinessService $readiness, GeographicCatalogService $catalog): void
    {
        $created = DB::transaction(function () use ($readiness) {
            $destination = Destination::where('country_code', 'NP')->where('is_active', true)
                ->where(fn ($query) => $query->where('slug', 'kathmandu-np')->orWhere('name', 'Kathmandu'))
                ->orderBy('id')->lockForUpdate()->first();
            if ($destination === null) {
                throw new RuntimeException('The Kathmandu planning seed requires the active Kathmandu destination.');
            }
            $category = AttractionCategory::firstOrCreate(['slug' => 'parks-and-gardens'], ['name' => 'Parks and gardens', 'is_active' => true]);
            $interest = InterestTag::firstOrCreate(['slug' => 'garden-design'], ['name' => 'Gardens and landscape design', 'is_active' => true]);
            $this->seedTransport();

            $existing = Attraction::where('slug', 'garden-of-dreams-kathmandu')
                ->orWhere(fn ($query) => $query->where('osm_type', 'way')->where('osm_id', 85650618))
                ->orWhere(fn ($query) => $query->where('destination_id', $destination->id)->where('name', 'Garden of Dreams'))
                ->exists();
            if ($existing) {
                return false;
            }
            $reviewed = [
                'destination_id' => $destination->id, 'category_id' => $category->id,
                'name' => 'Garden of Dreams', 'slug' => 'garden-of-dreams-kathmandu', 'place_type' => 'attraction',
                'description' => 'Historic garden at Kaiser Mahal in Kathmandu, with pavilions and fountains. The planning estimate uses the non-Nepali ticket price.',
                'address' => 'Tridevi Sadak, Kathmandu 44600, Nepal',
                'latitude' => '27.7138470', 'longitude' => '85.3146360', 'coordinate_source' => 'administrator',
                'coordinate_notes' => 'Approximate street approach from the September 2026 geotagged entrance photograph by Getlostforever, cross-checked with the operator address and OpenStreetMap garden way 85650618. Desk review only.',
                'coordinates_verified_at' => self::REVIEWED_ON,
                'estimated_visit_minutes' => 60, 'duration_source_notes' => 'Allow 60 minutes to see the grounds and pavilions. This is a planning allowance and can be adjusted.',
                'entrance_fee' => '400.00', 'fee_currency' => 'NPR', 'fee_basis' => 'per_person',
                'fee_source_notes' => 'Garden of Dreams Development Committee lists NPR 400 per non-Nepali visitor and NPR 150 per Nepali visitor. The estimate uses the non-Nepali rate. '.self::GARDEN_CONTACT,
                'indoor_outdoor' => 'outdoor',
                'accessibility_notes' => 'OpenStreetMap tags wheelchair access and wheelchair-accessible toilets as unavailable. Contact the venue to confirm current access needs.',
                'hours_status' => 'reviewed', 'hours_timezone' => 'Asia/Kathmandu',
                'hours_source_notes' => 'Regular visitor hours published by the Garden of Dreams Development Committee. Check directly for exceptional closures. '.self::GARDEN_CONTACT,
                'hours_verified_at' => self::REVIEWED_ON,
                'source_name' => 'Garden of Dreams Development Committee', 'source_url' => self::GARDEN_CONTACT,
                'website' => 'https://gardenofdreams.org.np/', 'verification_status' => 'verified',
                'last_verified_at' => self::REVIEWED_ON, 'is_active' => true,
            ];
            $place = Attraction::create($reviewed + [
                'osm_type' => 'way', 'osm_id' => 85650618, 'source_provider' => 'osm', 'data_source' => 'manual',
                'curated_fields' => [...array_keys($reviewed), 'tags', 'weekly_hours'],
            ]);
            $place->tags()->attach($interest->id, ['weight' => '1.0000']);
            foreach (range(0, 6) as $weekday) {
                $place->weeklyHours()->create(['day_of_week' => $weekday, 'opens_at' => '09:00', 'closes_at' => '21:00']);
            }
            $result = $readiness->check($place);
            if (! $result['ready']) {
                throw new RuntimeException('The Kathmandu seed failed the catalog readiness check: '.implode(' ', array_column($result['missing'], 'message')));
            }

            return true;
        }, 3);
        if ($created) {
            $catalog->invalidate();
        }
    }

    private function seedTransport(): void
    {
        $mode = TransportMode::firstOrCreate(['mode_code' => 'kathmandu-day-taxi'], [
            'name' => 'Kathmandu daytime metered taxi',
            'description' => 'Planning estimate for daytime petroleum taxis within Kathmandu Valley. Street-meter increments, waits and night rates can change the actual fare.',
            'routing_profile' => 'driving', 'is_active' => true,
        ]);
        $mode = TransportMode::whereKey($mode->id)->lockForUpdate()->firstOrFail();
        if ($mode->isSupported() && $mode->rates()->whereNull('destination_id')->doesntExist()) {
            // Mode-specific default lets traveler-entered local start/end coordinates be priced.
            $mode->rates()->create([
                'rate_method' => 'base_plus_per_km', 'base_fare' => '58.00', 'rate_per_km' => '60.00',
                'currency' => 'NPR', 'fare_basis' => 'per_vehicle', 'effective_from' => '2026-04-11',
                'verified_at' => self::REVIEWED_ON, 'is_active' => true,
                'source_notes' => 'Kathmandu Valley daytime petrol taxi estimate. Bagmati Gazette section 2 lists NPR 58 + NPR 12 per 200 m. Uses linear NPR 60/km. Waiting and night rates excluded. '.self::TAXI_NOTICE,
            ]);
        }
    }
}
