<?php

namespace App\Services\TravelPackages;

use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The mapped routes that appear beside the packages. A route that a published package describes is
 * shown as that package, so nothing is listed twice.
 */
final class TrekCatalog
{
    /** @return Collection<int, TrekkingRoute> */
    public function routesWithoutPackage(): Collection
    {
        $packaged = TravelPackage::visible()->whereNotNull('linked_route_id')->pluck('linked_route_id');

        return TrekkingRoute::where('is_active', true)->whereNotIn('id', $packaged)
            // An imported reference that supplements a route is part of that route's entry.
            ->whereNull('linked_route_id')
            ->with('stages')->orderBy('name')->get();
    }

    /** Routes that satisfy the list filters. A route has no interests, saved state or comparable price. */
    public function matching(array $filters): Collection
    {
        $type = $filters['type'] ?? null;
        if (! in_array($type, [null, 'trek', 'hike'], true) || ! empty($filters['interests']) || ! empty($filters['saved']) || isset($filters['budget'])) {
            return collect();
        }
        [$low, $high] = config('package_recommendations.durations')[$filters['duration'] ?? ''] ?? [null, null];
        $term = Str::lower(trim($filters['q'] ?? ''));

        return $this->routesWithoutPackage()->filter(fn (TrekkingRoute $route) => ($type === null || $route->route_type === $type)
            && ($term === '' || Str::contains(Str::lower($route->name.' '.$route->region.' '.$route->start_name.' '.$route->end_name), $term))
            && (empty($filters['region']) || $route->region === $filters['region'])
            && ($low === null || ($route->dayCount() >= $low && ($high === null || $route->dayCount() <= $high)))
            && (empty($filters['pace']) || (config('package_recommendations.pace')[$route->difficulty] ?? null) === $filters['pace']))
            ->values();
    }

    /** IDs of packages that are day hikes: paired with a mapped hike, or named as one. */
    public function hikePackageIds(): Collection
    {
        $hikes = TrekkingRoute::where('route_type', 'hike')->pluck('id');

        return TravelPackage::visible()->where(fn ($query) => $query->whereIn('linked_route_id', $hikes)->orWhere('name', 'like', '%Day Hike%'))->pluck('id');
    }

    /** The verified imported reference that prices a route with no package, if any. */
    public function reference(TrekkingRoute $route): ?TrekkingRoute
    {
        return TrekkingRoute::where('source_type', 'web_reference')->where('readiness_status', 'verified')->whereNotNull('published_price')
            ->where(fn ($query) => $query->whereKey($route->id)->orWhere('linked_route_id', $route->id))->orderBy('id')->first();
    }
}
