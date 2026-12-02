<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Geographic\LocalPlaceSearchRequest;
use App\Http\Requests\Geographic\PromoteSourcePlaceRequest;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\PlaceSearchService;
use App\Services\Geographic\SourcePlacePromotionService;
use Illuminate\Http\Request;

class SourcePlaceReviewController extends Controller
{
    public function index(LocalPlaceSearchRequest $request, PlaceSearchService $search)
    {
        return view('admin.geographic.sources', [
            'places' => $search->query($request->validated())->orderBy('id')->simplePaginate(25)->withQueryString(),
            'categories' => PlaceCategory::orderBy('name')->get(),
        ]);
    }

    public function show(Place $place)
    {
        $place->load('category');

        return view('admin.geographic.source-review', [
            'place' => $place, 'attraction' => $place->attraction(),
            'destinations' => Destination::where('is_active', true)->orderBy('name')->get(),
            'categories' => AttractionCategory::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function promote(Place $place, PromoteSourcePlaceRequest $request, SourcePlacePromotionService $promotion, GeographicCatalogService $catalog)
    {
        $attraction = $promotion->promote($place, $request->validated(), $request->user());
        $catalog->invalidate();

        return redirect()->route('admin.geographic.attractions.edit', $attraction)
            ->with('status', 'Source review complete. Existing attraction values are preserved; verify planning details in the editor.');
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:attraction_categories,name'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', 'unique:attraction_categories,slug'],
        ]);
        AttractionCategory::create($data + ['is_active' => true]);

        return back()->with('status', 'Attraction category created. Select it explicitly when promoting a source place.');
    }
}
