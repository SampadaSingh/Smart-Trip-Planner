<?php

namespace App\Services;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What a traveller has done and saved, as plain facts. Read-only and limited to that traveller's own records. */
final class TravelHistory
{
    /**
     * @return array{visited: list<int>, interests: array<string, float>, destinations: list<string>, typical_days: ?int, trips: int}
     *                                                                                                                                visited are attraction IDs; interests is a tag weight vector scaled to 1.
     */
    public function for(User $user, ?int $exceptTripId = null): array
    {
        $trips = $user->trips()->whereNull('archived_at')->with(['destinations:id,name', 'primaryDestination:id,name'])
            ->when($exceptTripId, fn ($query) => $query->whereKeyNot($exceptTripId))->get();
        $past = $trips->filter(fn (Trip $trip) => $trip->state() === TripLifecycle::COMPLETED);
        $completed = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->join('itinerary_versions as version', 'version.id', '=', 'day.itinerary_version_id')
            ->whereIn('version.trip_id', $trips->modelKeys())->where('version.status', 'active')->where('stop.status', 'completed')
            ->whereNotNull('stop.attraction_id')->pluck('stop.attraction_id');
        $recorded = DB::table('visit_records as visit')->join('itinerary_stops as stop', 'stop.id', '=', 'visit.itinerary_stop_id')
            ->where('visit.user_id', $user->id)->where('visit.action_type', 'completed')->where('visit.is_simulated', false)
            ->whereNotNull('stop.attraction_id')->pluck('stop.attraction_id');
        $visited = $completed->concat($recorded)->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $saved = DB::table('saved_places')->where('user_id', $user->id)->pluck('attraction_id');

        $weights = [];
        $add = function (int $tag, float $weight) use (&$weights) {
            $weights['tag-'.$tag] = ($weights['tag-'.$tag] ?? 0) + $weight;
        };
        foreach (DB::table('attraction_tags')->whereIn('attraction_id', $visited->concat($saved)->unique())->get() as $row) {
            $add((int) $row->tag_id, (float) $row->weight);
        }
        foreach (DB::table('trip_interests')->whereIn('trip_id', $past->modelKeys())->get() as $row) {
            $add((int) $row->tag_id, (float) $row->importance_weight);
        }
        $max = $weights ? max($weights) : 0;
        ksort($weights, SORT_STRING);
        $days = $past->map(fn (Trip $trip) => (int) $trip->start_date->diffInDays($trip->end_date) + 1)->median();

        return [
            'visited' => $visited->all(),
            'interests' => $max > 0 ? array_map(fn ($weight) => round($weight / $max, 4), array_filter($weights)) : [],
            'destinations' => $past->flatMap(fn (Trip $trip) => $trip->destinations->pluck('name')->whenEmpty(fn () => collect([$trip->primaryDestination?->name])))
                ->filter()->unique()->values()->all(),
            'typical_days' => $days === null ? null : (int) round($days),
            'trips' => $past->count(),
        ];
    }
}
