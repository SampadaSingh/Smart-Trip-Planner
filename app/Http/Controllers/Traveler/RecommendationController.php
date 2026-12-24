<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Trip;
use App\Services\TripDraftService;
use App\Services\TripLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RecommendationController extends Controller
{
    /**
     * Open a recommended sightseeing idea as a trip. An equivalent trip the traveller already has (same
     * single destination and length, not archived) is reused, so repeated clicks never create copies.
     * A new draft starts two weeks ahead at the destination centre; the traveller sets the budget and
     * their real starting point before the existing generator builds the day-wise itinerary.
     */
    public function plan(Request $request, TripDraftService $trips): RedirectResponse
    {
        Gate::authorize('create', Trip::class);
        $data = $request->validate([
            'destination_id' => ['required', 'integer'],
            'days' => ['required', 'integer', 'between:1,7'],
        ]);
        $days = (int) $data['days'];
        $destination = Destination::where('is_active', true)->whereIn('destination_type', ['city', 'town'])
            ->whereNotNull('latitude')->findOrFail($data['destination_id']);

        $existing = $request->user()->trips()->inState(...TripLifecycle::EDITABLE)->whereIn('trip_type', ['city', 'intercity'])->latest('id')->get()
            ->first(function (Trip $trip) use ($destination, $days) {
                $ids = DB::table('trip_destinations')->where('trip_id', $trip->id)->pluck('destination_id')->all() ?: array_filter([$trip->destination_id]);

                return array_map('intval', $ids) === [$destination->id] && (int) $trip->start_date->diffInDays($trip->end_date) + 1 === $days;
            });
        if ($existing !== null) {
            $version = DB::table('itinerary_versions')->where('trip_id', $existing->id)
                ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")->orderByDesc('id')->value('id');

            return $version !== null
                ? redirect()->route('traveler.itineraries.show', [$existing, $version])->with('status', 'You already saved an itinerary for this idea.')
                : redirect()->route('traveler.trips.show', $existing)->with('status', 'You already have a trip for this idea. Generate its itinerary when the settings are ready.');
        }

        $start = today('Asia/Kathmandu')->addDays(14);
        $preferences = $request->user()->preferences;
        $trip = $trips->create($request->user(), [
            'title' => $destination->name.' in '.$days.' '.($days === 1 ? 'day' : 'days'),
            'trip_type' => 'city', 'start_date' => $start->toDateString(), 'end_date' => $start->addDays($days - 1)->toDateString(),
            'timezone' => 'Asia/Kathmandu', 'traveler_count' => 1, 'budget_flexibility' => 'flexible',
            'travel_pace' => $preferences?->default_travel_pace ?? 'balanced', 'route_type' => 'return_to_start',
            'daily_start_time' => '09:00', 'daily_end_time' => '18:00', 'destination_ids' => [$destination->id],
            'start_location_text' => $destination->name.' centre (replace with your hotel)',
            'start_latitude' => $destination->latitude, 'start_longitude' => $destination->longitude,
        ]);

        return redirect()->route('traveler.trips.show', $trip)
            ->with('status', 'Trip created for '.$destination->name.'. Set your budget and starting point, then generate the day-by-day itinerary.');
    }
}
