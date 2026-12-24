<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Models\Destination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Listing plus modal fragments. Creating and updating still post to the existing
 * GeographicAdminController routes, so validation, scoring and audit logging are unchanged.
 */
class DestinationController extends Controller
{
    use RendersAdminModals;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(Destination::DESTINATION_TYPES)],
            'status' => ['nullable', Rule::in(Destination::STATUSES)],
            'province' => ['nullable', 'string', 'max:120'],
            'active' => ['nullable', 'in:yes,no'],
        ]);

        $destinations = Destination::query()
            ->select(['id', 'parent_id', 'name', 'slug', 'destination_type', 'province', 'district', 'latitude', 'longitude', 'status', 'readiness_status', 'is_active', 'data_source', 'updated_at'])
            ->with('parent:id,name')
            ->withCount('attractions')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('destination_type', $type))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['province'] ?? null, fn ($query, $province) => $query->where('province', $province))
            ->when($filters['active'] ?? null, fn ($query, $active) => $query->where('is_active', $active === 'yes'))
            ->orderByRaw("CASE destination_type WHEN 'city' THEN 0 WHEN 'town' THEN 1 WHEN 'village' THEN 3 ELSE 2 END")
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.destinations.index', [
            'destinations' => $destinations,
            'filters' => $filters,
            'provinces' => Destination::whereNotNull('province')->distinct()->orderBy('province')->limit(50)->pluck('province'),
        ]);
    }

    public function show(Request $request, Destination $destination): View
    {
        $destination->load('parent:id,name')->loadCount(['attractions', 'children']);

        return $this->modalView($request, 'admin.destinations.partials.details', ['destination' => $destination], $destination->name, 'admin.destinations.index');
    }

    public function create(Request $request): View
    {
        return $this->modalView($request, 'admin.destinations.partials.form', ['destination' => null], 'Add destination', 'admin.destinations.index', 'lg');
    }

    public function edit(Request $request, Destination $destination): View
    {
        return $this->modalView($request, 'admin.destinations.partials.form', ['destination' => $destination->load('parent:id,name')], 'Edit '.$destination->name, 'admin.destinations.index', 'lg');
    }
}
