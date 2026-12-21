<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DestinationController extends Controller
{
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
}
