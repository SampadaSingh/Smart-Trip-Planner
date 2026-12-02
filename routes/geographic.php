<?php

use App\Http\Controllers\Admin\CatalogReferenceController;
use App\Http\Controllers\Admin\GeographicAdminController;
use App\Http\Controllers\Admin\SourcePlaceReviewController;
use App\Http\Controllers\GeographicController;
use App\Http\Controllers\OsmPlaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/osm/places')->name('api.osm.places.')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [OsmPlaceController::class, 'search'])->name('index');
    Route::get('/search', [OsmPlaceController::class, 'search'])->name('search');
    Route::get('/autocomplete', [OsmPlaceController::class, 'search'])->name('autocomplete');
    Route::get('/bounds', [OsmPlaceController::class, 'search'])->name('bounds');
    Route::get('/nearby', [OsmPlaceController::class, 'nearby'])->name('nearby');
    Route::get('/{place}', [OsmPlaceController::class, 'show'])->whereNumber('place')->name('show');
});

Route::get('/explore', [GeographicController::class, 'explore'])->name('geographic.explore')->middleware('throttle:60,1');
Route::get('/source-places/{place}', [OsmPlaceController::class, 'page'])->whereNumber('place')->name('geographic.sources.show')->middleware('throttle:60,1');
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
});

Route::middleware(['auth', 'auth.session', 'role:traveler'])->group(function () {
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
    Route::post('/imports/{run}/retry', [GeographicAdminController::class, 'retry'])->name('imports.retry')->middleware('throttle:5,1');
    Route::post('/destinations', [GeographicAdminController::class, 'storeDestination'])->name('destinations.store');
    Route::put('/destinations/{destination}', [GeographicAdminController::class, 'updateDestination'])->name('destinations.update');
    Route::get('/attractions/{attraction}/edit', [GeographicAdminController::class, 'edit'])->name('attractions.edit');
    Route::put('/attractions/{attraction}', [GeographicAdminController::class, 'update'])->name('attractions.update');
});
