<?php

use App\Http\Controllers\Admin\CatalogReferenceController;
use App\Http\Controllers\Admin\GeographicAdminController;
use App\Http\Controllers\Admin\GeographicGovernanceController;
use App\Http\Controllers\Admin\SourcePlaceReviewController;
use App\Http\Controllers\DestinationLookupController;
use App\Http\Controllers\GeographicController;
use App\Http\Controllers\OsmPlaceController;
use App\Http\Controllers\TrekController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/osm/places')->name('api.osm.places.')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [OsmPlaceController::class, 'search'])->name('index');
    Route::get('/search', [OsmPlaceController::class, 'search'])->name('search');
    Route::get('/autocomplete', [OsmPlaceController::class, 'search'])->name('autocomplete');
    Route::get('/bounds', [OsmPlaceController::class, 'search'])->name('bounds');
    Route::get('/nearby', [OsmPlaceController::class, 'nearby'])->name('nearby');
    Route::get('/{place}', [OsmPlaceController::class, 'show'])->whereNumber('place')->name('show');
});

Route::get('/api/destinations/lookup', DestinationLookupController::class)->name('api.destinations.lookup')->middleware('throttle:120,1');
Route::get('/explore', [GeographicController::class, 'explore'])->name('geographic.explore')->middleware('throttle:60,1');
Route::get('/places/{attraction}', [GeographicController::class, 'show'])->name('geographic.places.show')->middleware('throttle:60,1');

Route::prefix('api/places')->name('api.places.')->middleware('throttle:60,1')->group(function () {
    Route::get('/search', [GeographicController::class, 'search'])->name('search');
    Route::get('/bounds', [GeographicController::class, 'bounds'])->name('bounds');
    Route::get('/nearby', [GeographicController::class, 'nearby'])->name('nearby');
    Route::get('/{attraction}', [GeographicController::class, 'detail'])->name('show');
});

Route::middleware(['auth', 'auth.session', 'role:traveler,admin', 'throttle:10,1'])->group(function () {
    Route::get('/api/geocode', [GeographicController::class, 'geocode'])->name('api.geocode.search');
    Route::get('/api/geocode/reverse', [GeographicController::class, 'reverse'])->name('api.geocode.reverse');
    Route::post('/api/routes/calculate', [GeographicController::class, 'route'])->name('api.routes.calculate');
    Route::post('/api/routes/matrix', [GeographicController::class, 'matrix'])->name('api.routes.matrix');
    Route::post('/api/routes/segments', [GeographicController::class, 'segments'])->name('api.routes.segments');
    Route::post('/api/routes/optimize', [GeographicController::class, 'optimizeRoute'])->name('api.routes.optimize');
});

Route::middleware(['auth', 'auth.session', 'role:traveler'])->group(function () {
    Route::post('/app/map-places/{place}', [GeographicController::class, 'select'])->whereNumber('place')->name('traveler.map-places.select')->middleware('throttle:30,1');
    Route::get('/app/saved-places', [GeographicController::class, 'saved'])->name('traveler.saved-places.index');
    Route::post('/app/saved-places/{attraction}', [GeographicController::class, 'save'])->name('traveler.saved-places.store')->middleware('throttle:30,1');
    Route::delete('/app/saved-places/{attraction}', [GeographicController::class, 'unsave'])->name('traveler.saved-places.destroy')->middleware('throttle:30,1');
});

Route::prefix('admin/geographic')->name('admin.geographic.')->middleware(['auth', 'auth.session', 'role:admin'])->group(function () {
    Route::prefix('references/{kind}')->where(['kind' => 'categories|interests|transport-modes|transport-rates'])->name('references.')->group(function () {
        Route::get('/', [CatalogReferenceController::class, 'index'])->name('index');
        Route::get('/create', [CatalogReferenceController::class, 'create'])->name('create');
        Route::post('/', [CatalogReferenceController::class, 'store'])->name('store');
        Route::get('/{reference}/edit', [CatalogReferenceController::class, 'edit'])->whereNumber('reference')->name('edit');
        Route::put('/{reference}', [CatalogReferenceController::class, 'store'])->whereNumber('reference')->name('update');
    });

    Route::get('/sources', [SourcePlaceReviewController::class, 'index'])->name('sources.index');
    Route::get('/sources/{place}', [SourcePlaceReviewController::class, 'show'])->whereNumber('place')->name('sources.show');
    Route::post('/sources/{place}/promote', [SourcePlaceReviewController::class, 'promote'])->whereNumber('place')->name('sources.promote')->middleware('throttle:30,1');
    Route::post('/categories', [SourcePlaceReviewController::class, 'storeCategory'])->name('categories.store');

    Route::get('/', [GeographicAdminController::class, 'index'])->name('index');
    Route::post('/imports', [GeographicAdminController::class, 'store'])->name('imports.store')->middleware('throttle:5,1');
    Route::get('/imports/{run}', [GeographicAdminController::class, 'status'])->name('imports.status')->middleware('throttle:30,1');
    Route::get('/imports/{run}/errors', [GeographicGovernanceController::class, 'downloadImportErrors'])->name('imports.errors');
    Route::post('/imports/{run}/retry', [GeographicAdminController::class, 'retry'])->name('imports.retry')->middleware('throttle:5,1');

    Route::post('/destinations', [GeographicAdminController::class, 'storeDestination'])->name('destinations.store');
    Route::put('/destinations/{destination}', [GeographicAdminController::class, 'updateDestination'])->name('destinations.update');

    Route::get('/quality', [GeographicGovernanceController::class, 'quality'])->name('quality.index');
    Route::post('/quality/run', [GeographicGovernanceController::class, 'runQualityAudit'])->name('quality.run');
    Route::get('/quality/export', [GeographicGovernanceController::class, 'exportQualityReport'])->name('quality.export');

    Route::get('/reviews', [GeographicGovernanceController::class, 'reviews'])->name('reviews.index');
    Route::post('/reviews/{task}/resolve', [GeographicGovernanceController::class, 'resolveReview'])->name('reviews.resolve');

    Route::get('/duplicates', [GeographicGovernanceController::class, 'duplicates'])->name('duplicates.index');
    Route::post('/duplicates/scan', [GeographicGovernanceController::class, 'scanDuplicates'])->name('duplicates.scan');
    Route::get('/duplicates/{candidate}', [GeographicGovernanceController::class, 'showDuplicate'])->name('duplicates.show');
    Route::post('/duplicates/{candidate}/merge', [GeographicGovernanceController::class, 'mergeDuplicate'])->name('duplicates.merge');
    Route::post('/duplicates/{candidate}/dismiss', [GeographicGovernanceController::class, 'dismissDuplicate'])->name('duplicates.dismiss');

    Route::post('/attractions/bulk-approve', [GeographicGovernanceController::class, 'bulkApproveAttractions'])->name('attractions.bulk-approve');
    Route::get('/attractions/{attraction}/edit', [GeographicAdminController::class, 'edit'])->name('attractions.edit');
    Route::put('/attractions/{attraction}', [GeographicAdminController::class, 'update'])->name('attractions.update');
    Route::post('/attractions/{attraction}/status', [GeographicGovernanceController::class, 'updateAttractionStatus'])->name('attractions.status');
    Route::post('/attractions/{attraction}/split', [GeographicGovernanceController::class, 'splitAttraction'])->name('attractions.split');
    Route::post('/attractions/{attraction}/aliases', [GeographicGovernanceController::class, 'storeAlias'])->name('attractions.aliases.store');
    Route::delete('/attractions/{attraction}/aliases/{alias}', [GeographicGovernanceController::class, 'destroyAlias'])->name('attractions.aliases.destroy');
    Route::post('/attractions/{attraction}/media', [GeographicGovernanceController::class, 'storeMedia'])->name('attractions.media.store');
    Route::delete('/attractions/{attraction}/media/{media}', [GeographicGovernanceController::class, 'destroyMedia'])->name('attractions.media.destroy');
});

Route::get('/treks', [TrekController::class, 'index'])->name('treks.index')->middleware('throttle:60,1');
Route::get('/treks/{trek}', [TrekController::class, 'show'])->name('treks.show')->middleware('throttle:60,1');
Route::post('/treks/{trek}/plan', [TrekController::class, 'plan'])->name('treks.plan')->middleware(['auth', 'auth.session', 'role:traveler', 'throttle:10,1']);
