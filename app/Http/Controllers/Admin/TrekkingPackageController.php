<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrekkingRoute;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TrekkingPackageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'region' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:published,draft'],
        ]);

        $treks = TrekkingRoute::query()
            ->withCount('stages')
            ->withMax('stages', 'day_number')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['difficulty'] ?? null, fn ($query, $difficulty) => $query->where('difficulty', $difficulty))
            ->when($filters['region'] ?? null, fn ($query, $region) => $query->where('region', $region))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'published'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.trekking.index', [
            'treks' => $treks,
            'filters' => $filters,
            'difficulties' => TrekkingRoute::whereNotNull('difficulty')->distinct()->orderBy('difficulty')->pluck('difficulty'),
            'regions' => TrekkingRoute::whereNotNull('region')->distinct()->orderBy('region')->pluck('region'),
        ]);
    }

    public function show(TrekkingRoute $trek): View
    {
        $trek->load('destination:id,name');
        // Stage geometry can be large; only whether a stored trail exists is needed here.
        $stages = $trek->stages()
            ->select(['id', 'trekking_route_id', 'stage_order', 'day_number', 'travel_mode', 'from_name', 'to_name', 'distance_km', 'walking_duration_minutes', 'elevation_gain_m', 'elevation_loss_m', 'max_altitude_m', 'from_latitude', 'from_longitude', 'to_latitude', 'to_longitude', 'geometry_source', 'source_name'])
            ->selectRaw('geometry_json IS NOT NULL AS has_geometry')
            ->get();

        return view('admin.trekking.show', ['trek' => $trek, 'stages' => $stages]);
    }
}
