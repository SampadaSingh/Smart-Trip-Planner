<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RendersAdminModals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TravelPackageRequest;
use App\Models\AdminActivityLog;
use App\Models\OsmImportRun;
use App\Models\TravelPackage;
use App\Models\TravelPackageLocalPrice;
use App\Models\TrekkingRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Review of imported travel packages: source, credits, itinerary and gaps, then publish. Only a reviewed
 * package can be published, and returning one to review unpublishes it.
 */
class TravelPackageController extends Controller
{
    use RendersAdminModals;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(array_keys(TravelPackage::TYPES))],
            'source' => ['nullable', 'string', 'max:60'],
            'import' => ['nullable', Rule::in(array_keys(TravelPackage::IMPORT_STATUSES))],
            'review' => ['nullable', 'in:pending,reviewed'],
            'status' => ['nullable', 'in:published,draft'],
        ]);
        $packages = TravelPackage::query()->withCount(['days', 'images'])
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('region', 'like', $like)->orWhere('trip_code', 'like', $like)->orWhere('source_url', 'like', $like));
            })
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('package_type', $type))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('source_key', $source))
            ->when($filters['import'] ?? null, fn ($query, $status) => $query->where('import_status', $status))
            ->when($filters['review'] ?? null, fn ($query, $status) => $query->where('review_status', $status))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_published', $status === 'published'))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return view('admin.travel-packages.index', [
            'packages' => $packages, 'filters' => $filters,
            'sources' => TravelPackage::distinct()->orderBy('source_name')->pluck('source_name', 'source_key'),
            'counts' => TravelPackage::selectRaw('package_type, COUNT(*) AS total')->groupBy('package_type')->pluck('total', 'package_type'),
            'pending' => TravelPackage::where('review_status', 'pending')->count(),
        ]);
    }

    public function show(Request $request, TravelPackage $package): View
    {
        $package->load(['days', 'images', 'linkedRoute:id,name,slug', 'reviewedBy:id,name']);

        return $this->modalView($request, 'admin.travel-packages.partials.details', [
            'package' => $package, 'missing' => $package->missingFields(), 'blockers' => $package->publicationBlockers(),
        ], $package->name, 'admin.travel-packages.index', 'lg');
    }

    public function edit(Request $request, TravelPackage $package): View
    {
        return $this->modalView($request, 'admin.travel-packages.partials.form', [
            'package' => $package, 'curatedRoutes' => TrekkingRoute::where('source_type', 'curated')->orderBy('name')->pluck('name', 'id'),
        ], 'Edit '.$package->name, 'admin.travel-packages.index', 'lg');
    }

    public function update(TravelPackageRequest $request, TravelPackage $package): RedirectResponse
    {
        $data = $request->validated();
        $before = $package->only(array_keys($data));
        $package->fill($data);
        $edited = array_values(array_intersect(array_keys($package->getDirty()), TravelPackage::EDITABLE_FIELDS));
        if ($edited !== []) {
            // The published label would otherwise contradict a corrected difficulty.
            if (in_array('difficulty', $edited, true)) {
                $package->difficulty_label = null;
                $edited[] = 'difficulty_label';
            }
            $package->locked_fields = array_values(array_unique(array_merge($package->locked_fields ?? [], $edited)));
            $package->missing_fields = array_keys($package->missingFields());
            $package->save();
            $this->log($request, 'travel.package.updated', $package, 'Corrected travel package '.$package->name, $before, $package->only(array_keys($data)));
        }

        return back()->with('status', $edited === [] ? 'Nothing was changed.' : 'Package updated. Corrected fields are kept on future imports.');
    }

    /** Save the Nepali rate of a package; an empty lowest price removes it. */
    public function localPrice(Request $request, TravelPackage $package): RedirectResponse
    {
        $before = $package->localPrice?->only(array_keys(TravelPackageLocalPrice::rules())) ?? [];
        if (blank($request->input('min_npr'))) {
            $package->localPrice?->delete();
            $after = [];
        } else {
            $after = $request->validate(TravelPackageLocalPrice::rules());
            $package->localPrice()->updateOrCreate([], $after);
        }
        $this->log($request, 'travel.package.local_price', $package, 'Changed the local price of '.$package->name, $before, $after);

        return back()->with('status', $after ? 'Local price saved.' : 'Local price removed.');
    }

    /** Mark as reviewed, or return to review (which also unpublishes). */
    public function review(Request $request, TravelPackage $package): RedirectResponse
    {
        $reviewed = $request->validate(['decision' => ['required', 'in:reviewed,pending']])['decision'] === 'reviewed';
        if ($reviewed && $package->days()->doesntExist()) {
            return back()->withErrors(['review' => 'A package without a day-by-day itinerary cannot be reviewed.']);
        }
        $fields = ['review_status', 'is_published', 'reviewed_at', 'reviewed_by_user_id'];
        $before = $package->only($fields);
        $package->forceFill($reviewed
            ? ['review_status' => 'reviewed', 'reviewed_at' => now(), 'reviewed_by_user_id' => $request->user()->id]
            : ['review_status' => 'pending', 'is_published' => false, 'reviewed_at' => null, 'reviewed_by_user_id' => null])->save();
        $this->log($request, $reviewed ? 'travel.package.reviewed' : 'travel.package.returned', $package,
            ($reviewed ? 'Reviewed' : 'Returned to review').' travel package '.$package->name, $before, $package->only($fields));

        return back()->with('status', $reviewed ? 'Package marked as reviewed. You can publish it now.'
            : 'Package returned to review and unpublished. The next import refreshes it from the source.');
    }

    public function publish(Request $request, TravelPackage $package): RedirectResponse
    {
        $publish = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];
        if ($publish && ($blockers = $package->publicationBlockers())) {
            return back()->withErrors(['publish' => 'Not published: '.implode('; ', $blockers).'.']);
        }
        $before = ['is_published' => $package->is_published];
        $package->forceFill(['is_published' => $publish])->save();
        $this->log($request, $publish ? 'travel.package.published' : 'travel.package.unpublished', $package,
            ($publish ? 'Published' : 'Unpublished').' travel package '.$package->name, $before, ['is_published' => $publish]);

        return back()->with('status', $publish ? 'Package published on the traveler package pages.' : 'Package unpublished.');
    }

    /** Import history with the errors of each run. */
    public function imports(): View
    {
        return view('admin.travel-packages.imports', [
            'runs' => OsmImportRun::where('source_provider', config('travel_packages.source.key'))->latest('id')->paginate(15),
        ]);
    }

    private function log(Request $request, string $action, TravelPackage $package, string $description, array $before, array $after): void
    {
        AdminActivityLog::create([
            'admin_user_id' => $request->user()->id, 'action' => $action, 'entity_type' => TravelPackage::class, 'entity_id' => $package->id,
            'description' => $description, 'old_values' => $before, 'new_values' => $after, 'created_at' => now(),
        ]);
    }
}
