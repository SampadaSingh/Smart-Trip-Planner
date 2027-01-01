<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DataManagementController;
use App\Http\Controllers\Admin\DestinationController as AdminDestinationController;
use App\Http\Controllers\Admin\PlaceController as AdminPlaceController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SystemMonitoringController;
use App\Http\Controllers\Admin\TransportPricingController;
use App\Http\Controllers\Admin\TravelPackageController as AdminTravelPackageController;
use App\Http\Controllers\Admin\TrekkingPackageController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Traveler\DashboardController as TravelerDashboardController;
use App\Http\Controllers\Traveler\ExpenseController;
use App\Http\Controllers\Traveler\ExpenseMemberController;
use App\Http\Controllers\Traveler\ItineraryController;
use App\Http\Controllers\Traveler\ProfileController as TravelerProfileController;
use App\Http\Controllers\Traveler\RecommendationController;
use App\Http\Controllers\Traveler\TripController;
use App\Http\Controllers\TravelPackageController;
use App\Services\Weather\SeasonGuide;
use App\Support\FestivalCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('landing');
Route::view('/privacy', 'pages.privacy')->name('privacy');
Route::get('/api/season', function (Request $request, SeasonGuide $guide) {
    $data = $request->validate(['latitude' => ['required', 'numeric', 'between:26,31'], 'longitude' => ['required', 'numeric', 'between:80,89'], 'indoor' => ['nullable', 'boolean'],
        'name' => ['nullable', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:100'], 'town' => ['nullable', 'string', 'max:100']]);

    return response()->json(['data' => $guide->summary(
        (float) $data['latitude'], (float) $data['longitude'], $data['name'] ?? '', $data['category'] ?? '', (bool) ($data['indoor'] ?? false), $data['town'] ?? '',
    )]);
})->middleware('throttle:60,1')->name('api.season');
Route::get('/festivals', function () {
    $months = FestivalCalendar::events()->filter(fn (array $event) => $event['to']->endOfDay()->isFuture())
        ->sortBy('from')->groupBy(fn (array $event) => $event['from']->format('F Y'));

    return view('pages.festivals', compact('months'));
})->name('festivals');
Route::get('/packages', [TravelPackageController::class, 'index'])->name('packages.index');
Route::get('/packages/{package}', [TravelPackageController::class, 'show'])->name('packages.show');

Route::get('/dashboard', function (Request $request) {
    return redirect()->route($request->user()->hasRole('admin') ? 'admin.dashboard' : 'traveler.dashboard');
})->middleware(['auth', 'auth.session', 'role:traveler,admin'])->name('dashboard');

Route::middleware(['auth', 'auth.session', 'role:traveler'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/packages/{package}/save', [TravelPackageController::class, 'save'])->name('packages.save')->middleware('throttle:30,1');
    Route::delete('/packages/{package}/save', [TravelPackageController::class, 'unsave'])->name('packages.unsave')->middleware('throttle:30,1');
});

Route::middleware(['auth', 'auth.session', 'role:traveler,admin'])->group(function () {
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'accountUpdate'])
        ->middleware('throttle:6,1')->name('account.password.update');
});

Route::middleware(['auth', 'auth.session', 'role:traveler'])
    ->prefix('app')
    ->name('traveler.')
    ->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses/invitations/{member}/decline', [ExpenseMemberController::class, 'decline'])->middleware('throttle:12,1')->name('expenses.decline');
        Route::post('/expenses/invitations/{member}', [ExpenseMemberController::class, 'accept'])->middleware('throttle:12,1')->name('expenses.accept');
        Route::get('/trips/{trip}/expenses', [ExpenseController::class, 'show'])->name('expenses.show');
        Route::get('/trips/{trip}/expenses/export', [ExpenseController::class, 'export'])->name('expenses.export');
        Route::post('/trips/{trip}/expenses', [ExpenseController::class, 'store'])->middleware('throttle:30,1')->name('expenses.store');
        Route::patch('/trips/{trip}/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/trips/{trip}/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::post('/trips/{trip}/expenses/{expense}/restore', [ExpenseController::class, 'restore'])->whereNumber('expense')->name('expenses.restore');
        Route::put('/trips/{trip}/expense-budget', [ExpenseController::class, 'budget'])->name('expenses.budget');
        Route::post('/trips/{trip}/expense-settlements', [ExpenseController::class, 'settlement'])->middleware('throttle:20,1')->name('expenses.settlement');
        Route::post('/trips/{trip}/expense-members', [ExpenseMemberController::class, 'store'])->middleware('throttle:12,1')->name('expenses.members.store');
        Route::delete('/trips/{trip}/expense-members/{member}', [ExpenseMemberController::class, 'destroy'])->name('expenses.members.destroy');
        Route::post('/trips/{trip}/itinerary-runs', [ItineraryController::class, 'store'])
            ->middleware('throttle:12,1')->name('itineraries.store');
        Route::get('/trips/{trip}/itinerary-runs/{run}', [ItineraryController::class, 'run'])
            ->whereNumber('run')->name('itineraries.run');
        Route::post('/trips/{trip}/itinerary-runs/{run}/cancel', [ItineraryController::class, 'cancel'])
            ->whereNumber('run')->name('itineraries.cancel');
        Route::get('/trips/{trip}/itineraries/{version}', [ItineraryController::class, 'show'])
            ->whereNumber('version')->name('itineraries.show');
        Route::get('/trips/{trip}/itineraries/{version}/print', [ItineraryController::class, 'print'])
            ->whereNumber('version')->name('itineraries.print');
        Route::get('/trips/{trip}/itineraries/{version}/calendar', [ItineraryController::class, 'calendar'])
            ->whereNumber('version')->name('itineraries.calendar');
        Route::post('/trips/{trip}/itinerary-sync', [ItineraryController::class, 'sync'])
            ->middleware('throttle:12,1')->name('itineraries.sync');
        Route::post('/trips/{trip}/itineraries/{version}/activate', [ItineraryController::class, 'activate'])
            ->whereNumber('version')->name('itineraries.activate');
        Route::post('/trips/{trip}/itineraries/{version}/edit', [ItineraryController::class, 'edit'])
            ->whereNumber('version')->middleware('throttle:12,1')->name('itineraries.edit');
        Route::post('/trips/{trip}/itineraries/{version}/replan', [ItineraryController::class, 'replan'])
            ->whereNumber('version')->middleware('throttle:12,1')->name('itineraries.replan');
        Route::post('/trips/{trip}/itineraries/{version}/add', [ItineraryController::class, 'add'])
            ->whereNumber('version')->middleware('throttle:12,1')->name('itineraries.add');
        Route::post('/trips/{trip}/itineraries/{version}/stops/{stop}/progress', [ItineraryController::class, 'progress'])
            ->whereNumber(['version', 'stop'])->name('itineraries.progress');
        Route::put('/trips/{trip}/stops', [TripController::class, 'stops'])->name('trips.stops');
        foreach (['archive', 'restore', 'complete'] as $action) {
            Route::post("/trips/{trip}/$action", [TripController::class, $action])->name("trips.$action");
        }
        Route::post('/trips/{trip}/duplicate', [TripController::class, 'duplicate'])->middleware('throttle:12,1')->name('trips.duplicate');
        Route::resource('trips', TripController::class);
        Route::get('/dashboard', TravelerDashboardController::class)->name('dashboard');
        Route::post('/recommendations/plan', [RecommendationController::class, 'plan'])->middleware('throttle:12,1')->name('recommendations.plan');
        Route::get('/profile', [TravelerProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [TravelerProfileController::class, 'update'])
            ->middleware('throttle:10,1')->name('profile.update');
    });

Route::middleware(['auth', 'auth.session', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::get('/destinations', [AdminDestinationController::class, 'index'])->name('destinations.index');
        // Modal fragments; saving still goes through the existing admin.geographic.destinations.* routes.
        Route::get('/destinations/create', [AdminDestinationController::class, 'create'])->name('destinations.create');
        Route::get('/destinations/{destination}', [AdminDestinationController::class, 'show'])->whereNumber('destination')->name('destinations.show');
        Route::get('/destinations/{destination}/edit', [AdminDestinationController::class, 'edit'])->whereNumber('destination')->name('destinations.edit');
        Route::get('/places', [AdminPlaceController::class, 'index'])->name('places.index');
        // Saving uses the existing admin.geographic.attractions.update route and its validation.
        Route::get('/places/{attraction}', [AdminPlaceController::class, 'show'])->whereNumber('attraction')->name('places.show');
        Route::get('/places/{attraction}/edit', [AdminPlaceController::class, 'edit'])->whereNumber('attraction')->name('places.edit');
        Route::get('/trekking-packages', [TrekkingPackageController::class, 'index'])->name('trekking-packages.index');
        Route::get('/trekking-packages/create', [TrekkingPackageController::class, 'create'])->name('trekking-packages.create');
        Route::post('/trekking-packages', [TrekkingPackageController::class, 'store'])->middleware('throttle:30,1')->name('trekking-packages.store');
        Route::get('/trekking-packages/{trek}', [TrekkingPackageController::class, 'show'])->name('trekking-packages.show');
        Route::get('/trekking-packages/{trek}/edit', [TrekkingPackageController::class, 'edit'])->name('trekking-packages.edit');
        Route::put('/trekking-packages/{trek}', [TrekkingPackageController::class, 'update'])->middleware('throttle:30,1')->name('trekking-packages.update');
        Route::post('/trekking-packages/{trek}/verify', [TrekkingPackageController::class, 'verify'])->middleware('throttle:30,1')->name('trekking-packages.verify');
        Route::post('/trekking-packages/{trek}/publish', [TrekkingPackageController::class, 'publish'])->middleware('throttle:30,1')->name('trekking-packages.publish');
        // Imported travel packages (treks, expeditions, tours), reviewed under the Trekking Packages section.
        Route::get('/travel-packages', [AdminTravelPackageController::class, 'index'])->name('travel-packages.index');
        Route::get('/travel-packages/imports', [AdminTravelPackageController::class, 'imports'])->name('travel-packages.imports');
        Route::get('/travel-packages/{package}', [AdminTravelPackageController::class, 'show'])->name('travel-packages.show');
        Route::get('/travel-packages/{package}/edit', [AdminTravelPackageController::class, 'edit'])->name('travel-packages.edit');
        Route::put('/travel-packages/{package}', [AdminTravelPackageController::class, 'update'])->middleware('throttle:30,1')->name('travel-packages.update');
        Route::post('/travel-packages/{package}/review', [AdminTravelPackageController::class, 'review'])->middleware('throttle:60,1')->name('travel-packages.review');
        Route::post('/travel-packages/{package}/publish', [AdminTravelPackageController::class, 'publish'])->middleware('throttle:60,1')->name('travel-packages.publish');
        Route::put('/travel-packages/{package}/local-price', [AdminTravelPackageController::class, 'localPrice'])->middleware('throttle:30,1')->name('travel-packages.local-price');
        Route::get('/transport-pricing', [TransportPricingController::class, 'index'])->name('transport-pricing.index');
        Route::get('/data-management', [DataManagementController::class, 'index'])->name('data-management.index');
        Route::get('/system-monitoring', [SystemMonitoringController::class, 'index'])->name('system-monitoring.index');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    });

require __DIR__.'/auth.php';
require __DIR__.'/geographic.php';
