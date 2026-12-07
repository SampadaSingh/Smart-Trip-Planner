<?php

namespace App\Http\Controllers;

use App\Models\TrekkingRoute;
use App\Models\TrekkingStage;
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

        return view('treks.index', [
            'routes' => $routes,
            'type' => $request->input('type'),
            'mapConfig' => ['tiles' => config('geographic.tiles'), 'trek' => [
                'routes' => $routes->map(fn (TrekkingRoute $route) => [
                    'name' => $route->name, 'url' => route('treks.show', $route), 'type' => $route->route_type,
                    'line' => $this->overview($route),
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
        foreach ($route->stages as $stage) {
            $stops[$stage->from_name] ??= ['name' => $stage->from_name, 'lat' => $stage->from_latitude, 'lng' => $stage->from_longitude, 'altitude' => null, 'day' => $stage->day_number];
            $stops[$stage->to_name] = ['name' => $stage->to_name, 'lat' => $stage->to_latitude, 'lng' => $stage->to_longitude,
                'altitude' => $stage->overnight_altitude_m, 'day' => $stage->day_number];
        }

        return [
            'stages' => $route->stages->reject(fn (TrekkingStage $stage) => $stage->travel_mode === 'rest')->map(fn (TrekkingStage $stage) => [
                'day' => $stage->day_number, 'mode' => $stage->travel_mode,
                'label' => 'Day '.$stage->day_number.': '.$stage->from_name.' → '.$stage->to_name,
                'source' => $stage->geometry_source ?? 'straight_line',
                'line' => array_map(fn ($point) => [$point[1], $point[0]], $stage->lineCoordinates()),
            ])->values()->all(),
            'stops' => array_values(array_filter($stops, fn ($stop) => $stop['lat'] !== null)),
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
