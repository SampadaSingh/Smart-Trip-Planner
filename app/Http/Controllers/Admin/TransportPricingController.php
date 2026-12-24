<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Models\TransportRouteFare;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only overview; editing stays in the existing reference tools and fare import command. */
class TransportPricingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', 'integer'],
            'validity' => ['nullable', 'string', 'max:40'],
        ]);

        $fares = TransportRouteFare::query()
            ->select(['id', 'transport_mode_id', 'origin', 'destination', 'distance_km', 'normal_fare', 'deluxe_fare', 'currency', 'fare_basis', 'evidence_type', 'validity_status', 'source_name', 'source_url', 'effective_from', 'effective_to', 'last_verified_at', 'is_active'])
            ->with('mode:id,name')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('origin', 'like', $like)->orWhere('destination', 'like', $like));
            })
            ->when($filters['mode'] ?? null, fn ($query, $id) => $query->where('transport_mode_id', $id))
            ->when($filters['validity'] ?? null, fn ($query, $validity) => $query->where('validity_status', $validity))
            ->orderBy('origin')->orderBy('destination')
            ->paginate(20, ['*'], 'fares_page')
            ->withQueryString();

        return view('admin.transport.index', [
            'modes' => TransportMode::withCount(['rates', 'routeFares'])->orderBy('name')->get(),
            'rates' => TransportRate::with(['mode:id,name', 'destination:id,name'])->orderBy('transport_mode_id')->orderByDesc('effective_from')->limit(100)->get(),
            'fares' => $fares,
            'filters' => $filters,
            'validityStates' => TransportRouteFare::whereNotNull('validity_status')->distinct()->orderBy('validity_status')->pluck('validity_status'),
            'routingProfiles' => config('geographic.osrm.profiles', []),
        ]);
    }
}
