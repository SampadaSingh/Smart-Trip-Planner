<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TrekkingPackageRequest;
use App\Models\AdminActivityLog;
use App\Models\TrekkingRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Package metadata is edited here. Stages and stored trail geometry keep coming
 * from catalog:import-treks and are shown read-only.
 */
class TrekkingPackageController extends Controller
{
    use RendersAdminModals;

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

    public function show(Request $request, TrekkingRoute $trek): View
    {
        $trek->load('destination:id,name');
        // Stage geometry can be large; only whether a stored trail exists is needed here.
        $stages = $trek->stages()
            ->select(['id', 'trekking_route_id', 'stage_order', 'day_number', 'travel_mode', 'from_name', 'to_name', 'distance_km', 'walking_duration_minutes', 'elevation_gain_m', 'elevation_loss_m', 'max_altitude_m', 'from_latitude', 'from_longitude', 'to_latitude', 'to_longitude', 'geometry_source', 'source_name'])
            ->selectRaw('geometry_json IS NOT NULL AS has_geometry')
            ->get();

        return $this->modalView($request, 'admin.trekking.partials.details', ['trek' => $trek, 'stages' => $stages], $trek->name, 'admin.trekking-packages.index', 'lg');
    }

    public function create(Request $request): View
    {
        return $this->modalView($request, 'admin.trekking.partials.form', ['trek' => null], 'Add trekking package', 'admin.trekking-packages.index', 'lg');
    }

    public function edit(Request $request, TrekkingRoute $trek): View
    {
        return $this->modalView($request, 'admin.trekking.partials.form', ['trek' => $trek], 'Edit '.$trek->name, 'admin.trekking-packages.index', 'lg');
    }

    public function store(TrekkingPackageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $base = Str::slug($data['name']) ?: 'trek';
        $slug = $base;
        for ($suffix = 2; TrekkingRoute::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        $trek = TrekkingRoute::create($data + ['slug' => $slug, 'readiness_status' => 'draft']);
        $this->log($request, 'trekking.package.created', $trek, 'Created trekking package '.$trek->name, null, $trek->only(array_keys($data)));

        return back()->with('status', 'Trekking package created. Stages are added with the trek import command.');
    }

    public function update(TrekkingPackageRequest $request, TrekkingRoute $trek): RedirectResponse
    {
        $data = $request->validated();
        $before = $trek->only(array_keys($data));
        $trek->update($data);
        $this->log($request, 'trekking.package.updated', $trek, 'Updated trekking package '.$trek->name, $before, $trek->only(array_keys($data)));

        return back()->with('status', 'Trekking package updated.');
    }

    private function log(Request $request, string $action, TrekkingRoute $trek, string $description, ?array $before, array $after): void
    {
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => TrekkingRoute::class,
            'entity_id' => $trek->id,
            'description' => $description,
            'old_values' => $before,
            'new_values' => $after,
            'created_at' => now(),
        ]);
    }
}
