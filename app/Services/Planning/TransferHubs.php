<?php

namespace App\Services\Planning;

use App\Algorithms\Haversine;
use App\Models\Destination;

/**
 * The town where a traveller changes from long-distance to local transport. A village is rarely on a long-distance
 * route, so its hub is the town the catalog files it under, or else the nearest town. Nothing is listed by hand.
 */
final class TransferHubs
{
    /**
     * @param  iterable<Destination>  $destinations
     * @return array<string, array{label: string, latitude: string, longitude: string}> by 'region-{id}'
     */
    public function for(iterable $destinations): array
    {
        $hubs = [];
        foreach ($destinations as $destination) {
            if ($destination->destination_type !== 'village' || $destination->latitude === null || $destination->longitude === null) {
                continue;
            }
            $hub = $this->usable($destination, $destination->parent) ?? $this->nearest($destination);
            if ($hub !== null) {
                $hubs['region-'.$destination->id] = ['label' => $hub->name, 'latitude' => (string) $hub->latitude, 'longitude' => (string) $hub->longitude];
            }
        }

        return $hubs;
    }

    private function nearest(Destination $destination): ?Destination
    {
        $reach = (float) config('planner.journey.hub_max_km') / 111;
        $lat = (float) $destination->latitude;
        $lng = (float) $destination->longitude;

        return Destination::where('is_active', true)->whereIn('destination_type', ['city', 'town'])
            ->whereBetween('latitude', [$lat - $reach, $lat + $reach])
            ->whereBetween('longitude', [$lng - $reach / cos(deg2rad($lat)), $lng + $reach / cos(deg2rad($lat))])
            ->orderBy('id')->get()
            ->filter(fn ($town) => $this->usable($destination, $town) !== null)
            ->sortBy(fn ($town) => $this->km($destination, $town))->first();
    }

    private function usable(Destination $destination, ?Destination $town): ?Destination
    {
        if ($town === null || ! $town->is_active || $town->latitude === null || $town->longitude === null
            || ! in_array($town->destination_type, ['city', 'town'], true)) {
            return null;
        }
        $km = $this->km($destination, $town);

        return $km >= (float) config('planner.journey.hub_min_km') && $km <= (float) config('planner.journey.hub_max_km') ? $town : null;
    }

    private function km(Destination $a, Destination $b): float
    {
        return Haversine::kilometers((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude);
    }
}
