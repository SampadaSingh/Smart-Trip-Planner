<?php

namespace App\Http\Controllers;

use App\Http\Requests\Geographic\LocalPlaceSearchRequest;
use App\Models\Place;
use App\Services\Geographic\PlaceSearchService;
use Illuminate\Http\JsonResponse;

class OsmPlaceController extends Controller
{
    public function search(LocalPlaceSearchRequest $request, PlaceSearchService $places): JsonResponse
    {
        return response()->json($request->routeIs('api.osm.places.bounds')
            ? $places->markers($request->validated())
            : $places->search($request->validated(), $request->routeIs('api.osm.places.autocomplete')));
    }

    public function nearby(LocalPlaceSearchRequest $request, PlaceSearchService $places): JsonResponse
    {
        return response()->json($places->nearby($request->validated()));
    }

    public function show(Place $place, PlaceSearchService $places): JsonResponse
    {
        $place->load('category');

        return response()->json(['data' => $places->serialize($place, null, true), 'attribution' => '© OpenStreetMap contributors, ODbL']);
    }
}
