<?php

namespace Database\Seeders;

use App\Models\Destination;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoTripSeeder extends Seeder
{
    /**
     * Seed useful trip shapes for local browser testing.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo trips may only be seeded in local or testing environments.');
        }

        $traveler = User::where('email', config('seed_accounts.traveler.email'))->first();
        if ($traveler === null) {
            throw new RuntimeException('The demo trip seed requires the demo traveler account.');
        }

        $destinations = Destination::whereIn('slug', [
            'kathmandu-np', 'pokhara-np', 'bhaktapur-np', 'dhulikhel-np', 'besisahar-np',
        ])->get()->keyBy('slug');

        $requiredDestinations = ['kathmandu-np', 'pokhara-np', 'bhaktapur-np', 'dhulikhel-np', 'besisahar-np'];
        $missing = array_diff($requiredDestinations, $destinations->keys()->all());
        if ($missing !== []) {
            throw new RuntimeException('The demo trip seed is missing destinations: '.implode(', ', $missing));
        }

        $trips = [
            [
                'title' => 'Annapurna Grand Tour',
                'trip_type' => 'trekking',
                'days' => 12,
                'budget_amount' => '180000.00',
                'traveler_count' => 2,
                'budget_flexibility' => 'flexible',
                'travel_pace' => 'relaxed',
                'destinations' => ['pokhara-np', 'besisahar-np'],
                'start_location_text' => 'Pokhara Lakeside',
                'end_location_text' => 'Pokhara Lakeside',
                'start_latitude' => '28.2095380',
                'start_longitude' => '83.9914020',
                'end_latitude' => '28.2095380',
                'end_longitude' => '83.9914020',
            ],
            [
                'title' => 'Kathmandu Valley Heritage Tour',
                'trip_type' => 'city',
                'days' => 5,
                'budget_amount' => '45000.00',
                'traveler_count' => 2,
                'budget_flexibility' => 'strict',
                'travel_pace' => 'balanced',
                'destinations' => ['kathmandu-np', 'bhaktapur-np', 'dhulikhel-np'],
                'start_location_text' => 'Thamel, Kathmandu',
                'end_location_text' => 'Tribhuvan International Airport',
                'start_latitude' => '27.7152',
                'start_longitude' => '85.3123',
                'end_latitude' => '27.6966',
                'end_longitude' => '85.3591',
            ],
            [
                'title' => 'Pokhara Budget Escape',
                'trip_type' => 'city',
                'days' => 3,
                'budget_amount' => '12000.00',
                'traveler_count' => 1,
                'budget_flexibility' => 'strict',
                'travel_pace' => 'balanced',
                'destinations' => ['pokhara-np'],
                'start_location_text' => 'Pokhara Bus Park',
                'end_location_text' => 'Pokhara Bus Park',
                'start_latitude' => '28.2019',
                'start_longitude' => '83.9856',
                'end_latitude' => '28.2019',
                'end_longitude' => '83.9856',
            ],
        ];

        DB::transaction(function () use ($traveler, $destinations, $trips): void {
            foreach ($trips as $tripData) {
                $destinationSlugs = $tripData['destinations'];
                $durationDays = $tripData['days'];
                unset($tripData['destinations']);
                unset($tripData['days']);

                $startDate = today()->addDays(30);
                $trip = $traveler->trips()->updateOrCreate(
                    ['title' => $tripData['title']],
                    [
                        ...$tripData,
                        'start_date' => $startDate,
                        'end_date' => $startDate->copy()->addDays($durationDays - 1),
                        'status' => 'planned',
                        'budget_currency' => 'NPR',
                        'timezone' => 'Asia/Kathmandu',
                        'route_type' => 'return_to_start',
                        'daily_start_time' => '08:00',
                        'daily_end_time' => '18:00',
                        'input_revision' => 1,
                    ],
                );

                $trip->destinations()->sync(collect($destinationSlugs)->mapWithKeys(
                    fn (string $slug, int $index): array => [$destinations[$slug]->id => ['sequence' => $index + 1]],
                )->all());

                DB::table('trip_preferences')->updateOrInsert(
                    ['trip_id' => $trip->id],
                    [
                        'indoor_outdoor_preference' => $trip->trip_type === 'trekking' ? 'outdoor' : 'mixed',
                        'include_meal_breaks' => true,
                        'include_rest_breaks' => true,
                        'scenic_detours' => $trip->trip_type === 'trekking',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        });

        $this->command?->info('Demo trips: 3 ready for the demo traveler.');
    }
}
