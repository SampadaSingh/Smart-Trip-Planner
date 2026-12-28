<?php

namespace Database\Seeders;

use App\Models\Destination;
use App\Models\TransportMode;
use App\Models\TransportRouteFare;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoadTransportModeSeeder extends Seeder
{
    private const ESTIMATE_DATE = '2026-12-04';

    private const FUEL_SOURCE = 'Nepal Oil Corporation petrol price reference, Kathmandu/Pokhara/Dipayal snapshot (accessed 2026-12-04): https://noc.org.np/petrol . NPR 200/litre is a configurable planning assumption, not a guaranteed current pump price. Fuel consumption is a planning assumption; excludes maintenance, parking and tolls.';

    private const INTERCITY_BUS = ['rate_method' => 'per_km', 'base_fare' => '0.00', 'rate_per_km' => '4.50', 'minimum_fare' => '25.00', 'fare_basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'source_notes' => 'Intercity bus estimate for routes the DoTM list does not name: NPR 4.50 per estimated km, minimum NPR 25. The DoTM list averages about NPR 3.6 per road km and estimated distances run short of hill roads. Tourist and deluxe tickets often cost more. https://www.dotm.gov.np/pages/find-rental-rates/'];

    private const KATHMANDU_BUS = ['rate_method' => 'base_plus_per_km', 'base_fare' => '19.00', 'rate_per_km' => '1.40', 'minimum_fare' => '25.00', 'fare_basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'source_notes' => 'Kathmandu Valley local bus estimate: minimum NPR 25, close to the Bagmati distance bands of April 2026. Student concessions are not applied. https://kathmandupost.com/province-no-3/2026/04/12/bagmati-revises-public-transport-fares-after-fuel-price-hike'];

    private const POKHARA_BUS = ['rate_method' => 'base_plus_per_km', 'base_fare' => '15.00', 'rate_per_km' => '3.00', 'minimum_fare' => '25.00', 'fare_basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'source_notes' => 'Pokhara city bus estimate: minimum NPR 25, then about NPR 3 per km (Gandaki notice of May 2026 as reported, not checked). https://sastosawari.github.io/'];

    private const JEEP_RATE = ['rate_method' => 'per_km', 'base_fare' => '0.00', 'rate_per_km' => '8.00', 'minimum_fare' => '100.00', 'fare_basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'source_notes' => 'Shared Sumo/jeep seat estimate for routes without a listed fare: NPR 8 per estimated km, minimum NPR 100. A planning assumption, about 1.75 times the bus rate, in line with the Gandaki jeep and bus rates as reported. https://sastosawari.github.io/'];

    private const HETAUDA_SUMO = 'https://explorehetauda.com/guides/kathmandu-to-hetauda-routes-sumo-guide';

    private const OKAY_HIACE = 'https://www.okayjourney.com/yatayat/west-nepal-hiace';

    /** Fares the DoTM list does not name: mode, destination, road km, seat fare, dearer class, evidence, and the origin if not Kathmandu. */
    private const RESEARCHED_FARES = [
        ['public-bus', 'Hetauda', 92, '400.00', null, 'https://www.dotm.gov.np/pages/find-rental-rates/', 'Estimated from the listed Kathmandu-Hetauda-Birgunj fare'],
        ['public-bus', 'Bharatpur', 150, '600.00', '1000.00', 'https://briefnepal.com/travel/route/kathmandu-to-chitwan', 'Ordinary and tourist bus tickets to Chitwan'],
        ['sumo-jeep', 'Hetauda', 92, '600.00', null, self::HETAUDA_SUMO, 'Shared Sumo by Kanti Lokpath'],
        ['sumo-jeep', 'Pokhara', 202, '850.00', null, self::OKAY_HIACE, 'Shared Hiace seat (listing date unclear)'],
        ['sumo-jeep', 'Gorkha', 141, '640.00', null, self::OKAY_HIACE, 'Shared Hiace seat (listing date unclear)'],
        ['sumo-jeep', 'Birgunj', 135, '1000.00', null, 'https://gomygo.com/blogs/kathmandu-to-birgunj-bus-2026', 'Hiace seat by the short hill road'],
        ['sumo-jeep', 'Janakpur', 225, '1150.00', null, 'https://gomygo.com/blogs/kathmandu-to-janakpur-bus', 'Hiace seat by the BP Highway'],
        ['sumo-jeep', 'Dharan', 400, '1900.00', null, 'https://gomygo.com/blogs/kathmandu-to-dharan-bus-2026', 'Hiace seat'],
        ['sumo-jeep', 'Jiri', 188, '1200.00', null, 'https://vehiclehiringnepal.com/kathmandu-to-jiri-by-private-jeep/', 'Shared jeep seat'],
        ['sumo-jeep', 'Bharatpur', 78, '350.00', null, 'https://explorehetauda.com/guides/hetauda-to-chitwan-distance-and-travel-guide', 'Shared Sumo from Hetauda', 'Hetauda'],
        ['sumo-jeep', 'Salleri', 265, '3500.00', null, 'https://www.nepalindependentguide.com/kathmandu-to-salleri-jeep-price/', 'Shared jeep seat to Solukhumbu'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $modes = [
                'walking' => ['name' => 'Walking', 'description' => 'No fare. Time and distance use a configurable straight-line detour estimate; no pedestrian path is claimed.', 'routing_profile' => null, 'speed_min_kph' => '3.00', 'speed_max_kph' => '6.00', 'estimated_speed_kph' => '4.50', 'distance_factor' => '1.35'],
                'bicycle' => ['name' => 'Bicycle (owned)', 'description' => 'No owned-bike fare. Time and distance are estimates, not cycle-route evidence. Rental is optional.', 'routing_profile' => null, 'speed_min_kph' => '10.00', 'speed_max_kph' => '20.00', 'estimated_speed_kph' => '14.00', 'distance_factor' => '1.30'],
                'motorcycle-scooter' => ['name' => 'Motorcycle / scooter (owned)', 'description' => 'Fuel cost and travel time are estimates; no motorcycle-specific route geometry is available.', 'routing_profile' => null, 'speed_min_kph' => '20.00', 'speed_max_kph' => '60.00', 'estimated_speed_kph' => '28.00', 'distance_factor' => '1.30'],
                'private-car' => ['name' => 'Private car (own vehicle)', 'description' => 'Fuel operating estimate per vehicle; parking, tolls and maintenance excluded.', 'routing_profile' => 'driving', 'speed_min_kph' => '20.00', 'speed_max_kph' => '70.00'],
                'sumo-jeep' => ['name' => 'Sumo / jeep (shared)', 'description' => 'Shared seat fare and time are planning estimates. No verified departure or stand is claimed.', 'routing_profile' => null, 'speed_min_kph' => '20.00', 'speed_max_kph' => '50.00', 'estimated_speed_kph' => '30.00', 'distance_factor' => '1.30'],
                'public-bus' => ['name' => 'Public bus', 'description' => 'Passenger fare and time are planning estimates. No verified service route, stop or timetable is available.', 'routing_profile' => null, 'speed_min_kph' => '12.00', 'speed_max_kph' => '50.00', 'estimated_speed_kph' => '20.00', 'distance_factor' => '1.30'],
                'hired-car' => ['name' => 'Hired car', 'description' => 'Road geometry is available; a reviewed vehicle hire rate is needed to price it.', 'routing_profile' => 'driving', 'speed_min_kph' => '20.00', 'speed_max_kph' => '70.00'],
                'kathmandu-day-taxi' => ['name' => 'Kathmandu daytime metered taxi', 'description' => 'Kathmandu Valley daytime petroleum taxi estimate; waiting, night rates and meter increments are excluded.', 'routing_profile' => 'driving', 'speed_min_kph' => '15.00', 'speed_max_kph' => '50.00'],
            ];
            foreach ($modes as $code => $attributes) {
                TransportMode::firstOrCreate(['mode_code' => $code], $attributes + ['is_active' => true]);
            }
            $legacyDescriptions = [
                'walking' => 'No transport fare. A walking route and travel time need a pedestrian routing dataset.',
                'bicycle' => 'No fare for an owned bicycle. Rental is optional and needs a separate selected pricing policy.',
                'motorcycle-scooter' => 'Fuel operating estimate, not a commercial passenger fare. Motorcycle routing/time is not configured.',
                'public-bus' => 'Passenger fare estimate only. No service timetable or bus-specific travel time is configured.',
            ];
            foreach ($legacyDescriptions as $code => $description) {
                TransportMode::where('mode_code', $code)->where('description', $description)->whereNull('routing_profile')
                    ->whereNull('estimated_speed_kph')->update(['estimated_speed_kph' => $modes[$code]['estimated_speed_kph'],
                        'distance_factor' => $modes[$code]['distance_factor'], 'description' => $modes[$code]['description']]);
            }

            // Correct only the untouched legacy bus mapping. Administrator edits remain authoritative.
            TransportMode::where('mode_code', 'public-bus')->where('routing_profile', 'driving')
                ->where('description', 'Road distance only. Stops, schedules, availability and fares need local review before an itinerary can be priced.')
                ->update(['routing_profile' => null, 'description' => $modes['public-bus']['description']]);

            $walking = TransportMode::where('mode_code', 'walking')->firstOrFail();
            $bicycle = TransportMode::where('mode_code', 'bicycle')->firstOrFail();
            $motorcycle = TransportMode::where('mode_code', 'motorcycle-scooter')->firstOrFail();
            $car = TransportMode::where('mode_code', 'private-car')->firstOrFail();
            $bus = TransportMode::where('mode_code', 'public-bus')->firstOrFail();
            $taxi = TransportMode::where('mode_code', 'kathmandu-day-taxi')->firstOrFail();

            $free = ['rate_method' => 'fixed', 'base_fare' => '0.00', 'rate_per_km' => '0.00', 'fare_basis' => 'per_person', 'cost_kind' => 'free'];
            $this->seedRate($walking, null, $free + ['source_notes' => 'Owned walking: no transport fare. Food/equipment excluded. Planner assumption.']);
            $this->seedRate($bicycle, null, $free + ['source_notes' => 'Owned bicycle: no operating fare. Rental, repairs and equipment excluded. Planner assumption.']);
            $this->seedRate($motorcycle, null, ['rate_method' => 'per_km', 'base_fare' => '0.00', 'rate_per_km' => '6.00', 'fare_basis' => 'per_vehicle', 'cost_kind' => 'operating', 'fuel_price_per_liter' => '200.00', 'fuel_liters_per_100km' => '3.00', 'capacity_per_vehicle' => 2, 'source_notes' => self::FUEL_SOURCE.' Scooter assumption: 3 litres/100 km.']);
            $this->upgradeLegacyCarRate($car);
            $this->seedRate($car, null, ['rate_method' => 'per_km', 'base_fare' => '0.00', 'rate_per_km' => '16.00', 'fare_basis' => 'per_vehicle', 'cost_kind' => 'operating', 'fuel_price_per_liter' => '200.00', 'fuel_liters_per_100km' => '8.00', 'capacity_per_vehicle' => 4, 'source_notes' => self::FUEL_SOURCE.' Car assumption: 8 litres/100 km.']);
            $this->upgradeLegacyBusRate($bus, null, '0.00', '3.00', self::INTERCITY_BUS);
            $this->seedRate($bus, null, self::INTERCITY_BUS);
            foreach (['Kathmandu' => self::KATHMANDU_BUS, 'Lalitpur' => self::KATHMANDU_BUS, 'Bhaktapur' => self::KATHMANDU_BUS, 'Pokhara' => self::POKHARA_BUS] as $name => $rate) {
                // Far-western villages share some of these names; the city is the one listed first.
                $destination = Destination::where('country_code', 'NP')->where('name', $name)->orderBy('id')->first();
                if ($destination !== null) {
                    $this->upgradeLegacyBusRate($bus, $destination->id, '13.00', '1.00', $rate);
                    $this->seedRate($bus, $destination->id, $rate);
                }
            }
            $jeep = TransportMode::where('mode_code', 'sumo-jeep')->firstOrFail();
            $this->seedRate($jeep, null, self::JEEP_RATE);
            $this->seedResearchedFares(['public-bus' => $bus, 'sumo-jeep' => $jeep]);
            $this->upgradeLegacyTaxiRate($taxi);
            $this->seedRate($taxi, null, ['rate_method' => 'base_plus_per_km', 'base_fare' => '58.00', 'rate_per_km' => '60.00', 'fare_basis' => 'per_vehicle', 'cost_kind' => 'passenger_fare', 'capacity_per_vehicle' => 4, 'effective_from' => '2026-04-11', 'source_notes' => 'Kathmandu daytime petroleum taxi linear planning estimate: NPR 58 base + NPR 12 per 200 m from Bagmati fare notice. Waiting, night rates and meter increments excluded. https://molet.bagamati.gov.np/content/60/notification-regarding-fare-determination-adjustment-of-public-vehicles/']);
            // A short taxi ride is rarely agreed below this, whatever the meter formula says. Planner assumption.
            $taxi->rates()->whereNull('destination_id')->whereNull('minimum_fare')->where('base_fare', '58.00')->where('rate_per_km', '60.00')
                ->update(['minimum_fare' => '300.00']);
        }, 3);
    }

    private function seedRate(TransportMode $mode, ?int $destinationId, array $attributes): void
    {
        if ($mode->rates()->where('destination_id', $destinationId)->exists()) {
            return;
        }
        $mode->rates()->create($attributes + [
            'destination_id' => $destinationId, 'currency' => 'NPR', 'effective_from' => self::ESTIMATE_DATE,
            'verified_at' => self::ESTIMATE_DATE, 'is_estimate' => true, 'is_active' => true,
        ]);
    }

    private function upgradeLegacyCarRate(TransportMode $car): void
    {
        $car->rates()->whereNull('destination_id')->where('rate_method', 'fixed')
            ->where('base_fare', '0.00')->where('rate_per_km', '0.00')
            ->where('is_active', true)->where('source_notes', 'like', 'Planner assumption: a traveler-owned car has no passenger fare.%')
            ->update(['rate_method' => 'per_km', 'rate_per_km' => '16.00', 'fare_basis' => 'per_vehicle', 'cost_kind' => 'operating', 'fuel_price_per_liter' => '200.00', 'fuel_liters_per_100km' => '8.00', 'capacity_per_vehicle' => 4, 'is_estimate' => true, 'source_notes' => self::FUEL_SOURCE.' Car assumption: 8 litres/100 km.']);
    }

    /** Replace an earlier seeded bus estimate. A rate an administrator has changed is left alone. */
    private function upgradeLegacyBusRate(TransportMode $bus, ?int $destinationId, string $base, string $perKm, array $rate): void
    {
        $bus->rates()->where('destination_id', $destinationId)->where('base_fare', $base)->where('rate_per_km', $perKm)
            ->where(fn ($query) => $query->where('source_notes', 'like', 'Intercity/unknown-region passenger planning approximation, NPR 3/km%')
                ->orWhere('source_notes', 'like', 'Kathmandu Valley local bus planning approximation, max(NPR 18%'))
            ->update($rate + ['verified_at' => '2026-12-28']);
    }

    /** @param array<string, TransportMode> $modes */
    private function seedResearchedFares(array $modes): void
    {
        foreach (self::RESEARCHED_FARES as $row) {
            [$code, $place, $km, $fare, $dearer, $url, $details] = $row;
            $origin = $row[7] ?? 'Kathmandu';
            $identity = ['transport_mode_id' => $modes[$code]->id,
                'source_record_id' => 'research-'.strtolower($place).($origin === 'Kathmandu' ? '' : '-from-'.strtolower($origin))];
            if (TransportRouteFare::where($identity)->exists()) {
                continue;
            }
            TransportRouteFare::create($identity + [
                'content_hash' => hash('sha256', implode('|', [$code, $place, $km, $fare])),
                'origin' => $origin, 'origin_key' => strtolower($origin), 'destination' => $place, 'destination_key' => strtolower($place),
                'route_details' => $details, 'distance_km' => $km, 'normal_fare' => $fare, 'deluxe_fare' => $dearer,
                'currency' => 'NPR', 'fare_basis' => 'per_person', 'evidence_type' => 'researched', 'validity_status' => 'pending',
                'is_active' => true, 'source_name' => 'Web research: '.parse_url($url, PHP_URL_HOST), 'source_url' => $url,
                'last_verified_at' => '2026-12-28',
            ]);
        }
    }

    private function upgradeLegacyTaxiRate(TransportMode $taxi): void
    {
        $taxi->rates()->whereNull('destination_id')->where('rate_method', 'base_plus_per_km')
            ->where('base_fare', '58.00')->where('rate_per_km', '60.00')
            ->where('source_notes', 'like', 'Kathmandu Valley daytime petrol taxi estimate.%')
            ->update(['cost_kind' => 'passenger_fare', 'is_estimate' => true, 'capacity_per_vehicle' => 4]);
    }
}
