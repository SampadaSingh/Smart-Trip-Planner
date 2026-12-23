<?php

namespace App\Http\Controllers;

use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Services\Geographic\TrailPointSampler;
use App\Services\TravelPackages\VisitorType;
use App\Services\TripDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public pages for imported trekking and hiking routes. */
class TrekController extends Controller
{
    private const OVERVIEW_POINTS = 120;

    public function index(Request $request): View
    {
        $request->validate(['type' => ['nullable', 'in:trek,hike']]);
        $routes = TrekkingRoute::where('is_active', true)
            ->when($request->input('type'), fn ($query, $type) => $query->where('route_type', $type))
            ->with('stages')->orderBy('route_type')->orderBy('name')->get();

        // Published package prices come only from administrator-verified references, in their own currency.
        $packages = TrekkingRoute::where('source_type', 'web_reference')->where('readiness_status', 'verified')
            ->whereNotNull('published_price')->get(['id', 'linked_route_id', 'published_price', 'price_currency'])
            ->keyBy(fn ($package) => $package->linked_route_id ?? $package->id)
            ->union(TravelPackage::visible()->whereNotNull('linked_route_id')->whereNotNull('published_price')->whereNotNull('price_currency')
                ->orderByDesc('id')->get(['id', 'linked_route_id', 'published_price', 'price_currency'])->keyBy('linked_route_id'));

        $visitor = VisitorType::current();
        $local = $visitor === 'nepali';
        if ($local) {
            // Published prices are foreigner rates, so only a linked travel package can supply a local one.
            $packages = TravelPackage::visible()->whereNotNull('linked_route_id')->with('localPrice')->get()->keyBy('linked_route_id');
        }

        if (! $visitor) {
            $packages = collect();
        }

        return view('treks.index', [
            'local' => $local,
            'routes' => $routes,
            'packages' => $packages,
            'type' => $request->input('type'),
            'mapConfig' => ['tiles' => config('geographic.tiles'), 'trek' => [
                'routes' => $routes->map(fn (TrekkingRoute $route) => [
                    'name' => $route->name, 'url' => route('treks.show', $route), 'type' => $route->route_type,
                    'line' => $this->overview($route),
                    'estimated' => $route->stages->contains(fn ($stage) => ! in_array($stage->geometry_source, ['walking_router', 'road_router'], true)),
                ])->values()->all(),
            ]],
        ]);
    }

    public function show(TrekkingRoute $trek): View
    {
        abort_unless($trek->is_active, 404);
        $trek->load(['stages', 'destination']);

        return view('treks.show', [
            'route' => $trek,
            'days' => $trek->stages->groupBy('day_number'),
            'packages' => TravelPackage::visible()->where('linked_route_id', $trek->id)->orderBy('name')->get(['id', 'name', 'slug']),
            'mapConfig' => ['tiles' => config('geographic.tiles'), 'trek' => self::stageMap($trek)],
        ]);
    }

    /** Create a draft trekking/hiking trip that follows this route, starting two weeks from today. */
    public function plan(Request $request, TrekkingRoute $trek, TripDraftService $trips): RedirectResponse
    {
        abort_unless($trek->is_active, 404);
        $trek->load('stages');
        $first = $trek->stages->first();
        $last = $trek->stages->last();
        abort_if($first === null, 404);
        $start = today('Asia/Kathmandu')->addDays(14);
        // Leave one spare day on high treks for weather or acclimatisation.
        $days = $trek->dayCount() + (! $trek->isHike() && ($trek->max_altitude_m ?? 0) >= 3000 ? 1 : 0);
        $trip = $trips->create($request->user(), [
            'title' => $trek->name, 'trip_type' => $trek->isHike() ? 'hiking' : 'trekking', 'trekking_route_id' => $trek->id,
            'start_date' => $start->toDateString(), 'end_date' => $start->addDays($days - 1)->toDateString(),
            'timezone' => 'Asia/Kathmandu', 'traveler_count' => 1, 'budget_flexibility' => 'flexible', 'route_type' => 'open',
            'daily_start_time' => '07:00', 'daily_end_time' => '17:00',
            'start_location_text' => $first->from_name, 'start_latitude' => $first->from_latitude, 'start_longitude' => $first->from_longitude,
            'end_location_text' => $last->to_name, 'end_latitude' => $last->to_latitude, 'end_longitude' => $last->to_longitude,
        ] + ($trek->destination_id ? ['destination_ids' => [$trek->destination_id]] : []));

        return redirect()->route('traveler.trips.show', $trip)
            ->with('status', 'Trip created for '.$trek->name.'. Adjust the dates if needed, then generate the day-by-day plan.');
    }

    /** Map payload for one route: stage lines (walking path or straight estimate) and overnight stops. */
    public static function stageMap(TrekkingRoute $route): array
    {
        $stops = [];
        $stages = [];
        $trailPoints = [];
        $previous = null;
        foreach ($route->stages as $stage) {
            if ($previous === null || $previous->to_name !== $stage->from_name
                || (float) $previous->to_latitude !== (float) $stage->from_latitude || (float) $previous->to_longitude !== (float) $stage->from_longitude) {
                $stops[] = ['number' => count($stops) + 1, 'name' => $stage->from_name, 'lat' => $stage->from_latitude,
                    'lng' => $stage->from_longitude, 'altitude' => null, 'day' => $stage->day_number, 'kind' => 'Departure'];
            }
            $from = count($stops);
            $via = $stage->geometry_json['trail_stops'] ?? [];
            foreach ($via as $point) {
                $stops[] = ['number' => count($stops) + 1, 'name' => $point['name'], 'lat' => $point['latitude'],
                    'lng' => $point['longitude'], 'altitude' => null, 'day' => $stage->day_number, 'kind' => 'Trail stop'];
            }
            if ($stage->travel_mode === 'walk' && $stage->geometry_source === 'walking_router') {
                foreach (TrailPointSampler::sample($stage->lineCoordinates()) as $point) {
                    $trailPoints[] = $point + ['day' => $stage->day_number,
                        'label' => 'Walking trail · '.round($point['distance_meters'] / 1000, 1).' km from '.$stage->from_name];
                }
            }
            $stops[] = ['number' => count($stops) + 1, 'name' => $stage->to_name, 'lat' => $stage->to_latitude, 'lng' => $stage->to_longitude,
                'altitude' => $stage->overnight_altitude_m, 'day' => $stage->day_number,
                'kind' => $stage->travel_mode === 'rest' ? 'Rest / acclimatisation' : 'Arrival'];
            $stages[] = [
                'id' => $stage->id, 'from_stop' => $from, 'to_stop' => count($stops),
                'via' => array_column($via, 'name'),
                'day' => $stage->day_number, 'mode' => $stage->travel_mode,
                'label' => 'Day '.$stage->day_number.': '.$stage->from_name.' → '.$stage->to_name,
                'source' => $stage->geometry_source ?? 'straight_line',
                'line' => array_map(fn ($point) => [$point[1], $point[0]], $stage->lineCoordinates()),
            ];
            $previous = $stage;
        }

        return [
            'stages' => $stages,
            'trail_points' => $trailPoints,
            'stops' => array_values(array_filter($stops, fn ($stop) => $stop['lat'] !== null && $stop['lng'] !== null)),
        ];
    }

    /** Thin a whole route to a light polyline for the overview map. */
    private function overview(TrekkingRoute $route): array
    {
        $points = [];
        foreach ($route->stages as $stage) {
            if ($stage->travel_mode !== 'rest') {
                array_push($points, ...$stage->lineCoordinates());
            }
        }
        $step = max(1, (int) ceil(count($points) / self::OVERVIEW_POINTS));
        $kept = [];
        foreach ($points as $i => $point) {
            if ($i % $step === 0 || $i === count($points) - 1) {
                $kept[] = [$point[1], $point[0]];
            }
        }

        return $kept;
    }
}
