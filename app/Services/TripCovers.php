<?php

namespace App\Services;

use App\Models\Attraction;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A catalog photo for each trip: a chosen place first, otherwise a place in its first destination. */
final class TripCovers
{
    /**
     * @param  Collection<int, Trip>  $trips  with destinations loaded
     * @return array<int, string> image URL by trip ID; trips without a photo are left out
     */
    public function for(Collection $trips): array
    {
        $chosen = DB::table('trip_attraction_preferences as choice')->join('attractions', 'attractions.id', '=', 'choice.attraction_id')
            ->whereIn('choice.trip_id', $trips->modelKeys())->where('choice.is_selected', true)->whereNotNull('attractions.commons_image_url')
            ->orderByDesc('choice.stop_order')->pluck('attractions.commons_image_url', 'choice.trip_id');
        $first = fn (Trip $trip) => $trip->destinations->first()?->id ?? $trip->destination_id;
        $destinations = Attraction::where('is_active', true)->whereNotNull('commons_image_url')
            ->whereIn('destination_id', $trips->map($first)->filter()->unique())
            ->orderByDesc('quality_score')->orderByDesc('id')->get(['destination_id', 'commons_image_url'])
            ->keyBy('destination_id');

        return $trips->mapWithKeys(function (Trip $trip) use ($chosen, $destinations, $first) {
            $url = $chosen->get($trip->id) ?? $destinations->get($first($trip))?->commons_image_url;
            // Commons serves a resized copy when asked for a width.
            if ($url && str_contains($url, '/wiki/Special:FilePath/') && ! str_contains($url, '?')) {
                $url .= '?width=640';
            }

            return [$trip->id => $url];
        })->filter()->all();
    }
}
