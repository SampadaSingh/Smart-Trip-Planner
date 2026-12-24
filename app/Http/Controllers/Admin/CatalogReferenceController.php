<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Geographic\CatalogReferenceRequest;
use App\Models\TransportMode;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Planning\ReferenceCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CatalogReferenceController extends Controller
{
    use RendersAdminModals;

    private const LABELS = ['categories' => 'attraction category', 'interests' => 'interest tag', 'transport-modes' => 'transport mode', 'transport-rates' => 'transport rate'];

    private const HOME = ['categories' => 'admin.settings.index', 'interests' => 'admin.settings.index', 'transport-modes' => 'admin.transport-pricing.index', 'transport-rates' => 'admin.transport-pricing.index'];

    public function index(string $kind)
    {
        $class = ReferenceCatalogService::model($kind);
        Gate::authorize('viewAny', $class);
        $query = $class::query();
        if ($kind === 'transport-rates') {
            $query->with(['mode', 'destination']);
        }

        return view('admin.geographic.references', ['kind' => $kind, 'records' => $query->orderByDesc('id')->paginate(25)]);
    }

    public function create(Request $request, string $kind)
    {
        return $this->editor($request, $kind);
    }

    public function edit(Request $request, string $kind, int $reference)
    {
        return $this->editor($request, $kind, $reference);
    }

    /** Opens as a modal from Transport & Pricing and Settings; the full page remains the no-JavaScript fallback. */
    private function editor(Request $request, string $kind, ?int $id = null)
    {
        $class = ReferenceCatalogService::model($kind);
        $record = $id ? $class::findOrFail($id) : null;
        Gate::authorize($record ? 'update' : 'create', $record ?? $class);

        return $this->modalView($request, 'admin.geographic.partials.reference-form', ['kind' => $kind, 'record' => $record,
            'modes' => $kind === 'transport-rates' ? TransportMode::orderBy('name')->get() : collect(),
            'profiles' => config('geographic.osrm.profiles', []), 'currencies' => config('travel.currencies')],
            ($record ? 'Edit ' : 'Add ').self::LABELS[$kind], self::HOME[$kind], $kind === 'transport-rates' ? 'lg' : 'md');
    }

    public function store(CatalogReferenceRequest $request, ReferenceCatalogService $references, GeographicCatalogService $catalog)
    {
        $saved = $references->save($request->kind(), $request->record(), $request->validated(), $request->user());
        $catalog->invalidate();

        return redirect()->route('admin.geographic.references.edit', ['kind' => $request->kind(), 'reference' => $saved->id])->with('status', 'Reference saved. Existing relationships were retained.');
    }
}
