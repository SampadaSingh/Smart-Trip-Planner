<?php

namespace Database\Seeders;

use App\Models\Destination;
use App\Services\Geographic\GeographicCatalogService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DestinationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Source snapshot: place=city/town nodes in the supplied Nepal GeoJSONSeq.
        // Coordinates are OSM locality points, not verified visitor entrances.
        $destinations = [
            ['Kathmandu', 'city', 67157058, 27.7083170, 85.3205817],
            ['Pokhara', 'city', 29922899, 28.2095380, 83.9914020],
            ['Lalitpur', 'city', 723880699, 27.6765635, 85.3166069],
            ['Bhaktapur', 'city', 2035862217, 27.6711133, 85.4261675],
            ['Dhulikhel', 'city', 1833834697, 27.6189210, 85.5529170],
            ['Bharatpur', 'city', 567090203, 27.6811896, 84.4301652],
            ['Janakpur', 'city', 806482934, 26.7284541, 85.9249005],
            ['Dharan', 'city', 817072708, 26.8128974, 87.2839978],
            ['Biratnagar', 'city', 329222054, 26.4623007, 87.2816170],
            ['Hetauda', 'city', 296306218, 27.4295853, 85.0326586],
            ['Nepalgunj', 'city', 282864466, 28.0589030, 81.6258470],
            ['Dhangadhi', 'city', 1492980542, 28.7033040, 80.5670170],
            ['Tansen', 'town', 296197839, 27.8663660, 83.5469084],
            ['Besisahar', 'town', 293621413, 28.2313160, 84.3761440],
            ['Beni', 'town', 1043691512, 28.3444980, 83.5666350],
            ['Baglung', 'town', 1043713484, 28.2651055, 83.6029924],
            ['Lo Manthang', 'town', 973481984, 29.1828351, 83.9563037],
            ['Damak', 'city', 575591611, 26.6650146, 87.7011507],
            ['Birtamod', 'city', 575580459, 26.6433930, 87.9914702],
            ['Kohalpur', 'city', 296305204, 28.1987467, 81.6909134],
        ];

        $created = DB::transaction(function () use ($destinations): int {
            $created = 0;
            foreach ($destinations as [$name, $type, $osmId, $latitude, $longitude]) {
                $slug = Str::slug($name).'-np';
                $url = 'https://www.openstreetmap.org/node/'.$osmId;
                $existing = Destination::where('country_code', 'NP')->where(function ($query) use ($name, $slug, $url): void {
                    $query->where('source_url', $url)->orWhere('slug', $slug)
                        ->orWhere(fn ($locality) => $locality->where('name', $name)->whereIn('destination_type', ['city', 'town']));
                })->exists();
                if ($existing) {
                    continue;
                }
                $destination = Destination::firstOrCreate(['slug' => $slug], [
                    'name' => $name, 'destination_type' => $type, 'country_code' => 'NP',
                    'latitude' => $latitude, 'longitude' => $longitude,
                    'verification_source' => 'OpenStreetMap locality node (unverified seed snapshot)',
                    'source_url' => $url, 'verified_at' => null, 'is_active' => true,
                ]);
                $created += (int) $destination->wasRecentlyCreated;
            }

            return $created;
        });
        if ($created > 0) {
            app(GeographicCatalogService::class)->invalidate();
        }
        $this->command?->info("Destinations: {$created} added; ".(count($destinations) - $created).' existing matches preserved.');
    }
}
