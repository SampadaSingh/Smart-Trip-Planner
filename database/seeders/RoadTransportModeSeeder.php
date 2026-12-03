<?php

namespace Database\Seeders;

use App\Models\TransportMode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoadTransportModeSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $modes = [
                'private-car' => [
                    'name' => 'Private car (own vehicle)',
                    'description' => 'Road travel in your own car. The estimate has no passenger fare; fuel, parking, tolls and vehicle costs are outside the budget estimate.',
                ],
                'public-bus' => [
                    'name' => 'Public bus',
                    'description' => 'Road distance only. Stops, schedules, availability and fares need local review before an itinerary can be priced.',
                ],
                'hired-car' => [
                    'name' => 'Hired car',
                    'description' => 'Road distance only. Vehicle availability and a reviewed fare are needed before an itinerary can be priced.',
                ],
            ];

            foreach ($modes as $code => $attributes) {
                $mode = TransportMode::firstOrCreate(['mode_code' => $code], $attributes + [
                    'routing_profile' => 'driving', 'is_active' => true,
                ]);

                if ($code === 'private-car' && $mode->isSupported() && $mode->rates()->whereNull('destination_id')->doesntExist()) {
                    $mode->rates()->create([
                        'rate_method' => 'fixed', 'base_fare' => '0.00', 'rate_per_km' => '0.00',
                        'currency' => 'NPR', 'fare_basis' => 'per_person',
                        'effective_from' => today()->toDateString(), 'verified_at' => today()->toDateString(),
                        'source_notes' => 'Planner assumption: a traveler-owned car has no passenger fare. Fuel, parking, tolls and vehicle costs are excluded from the estimate.',
                        'is_active' => true,
                    ]);
                }
            }
        }, 3);
    }
}
