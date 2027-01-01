<?php

namespace App\Services;

use App\Models\Attraction;
use App\Models\ExpenseRecord;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Models\User;
use App\Services\Expenses\ExpenseMoney;
use App\Services\Expenses\TripExpenses;
use App\Services\Planning\TripItineraries;
use App\Services\Weather\WeatherSuitability;
use App\Support\ShortAddress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the dashboard shows beside the trip lists. Everything is read from saved records; nothing is stored. */
final class TravelerDashboard
{
    private const SHOWN_STOPS = 6;

    public function __construct(
        private TripLifecycle $lifecycle,
        private TripItineraries $itineraries,
        private WeatherSuitability $weather,
        private TripExpenses $expenses,
    ) {}

    /**
     * The trip under way, or the next one, with the plan for the day that matters: today, or its first day.
     *
     * @return array<string, mixed>
     */
    public function day(Trip $trip): array
    {
        $current = $trip->state() === TripLifecycle::CURRENT;
        $today = CarbonImmutable::now($trip->timezone ?: TripLifecycle::DEFAULT_TIMEZONE)->startOfDay();
        $start = CarbonImmutable::parse($trip->start_date->toDateString(), $today->timezone);
        $length = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $date = $current ? $today->toDateString() : $start->toDateString();
        $until = (int) $today->diffInDays($start);

        $saved = $this->itineraries->for($trip);
        $version = $saved['active'] ?? $saved['proposal'];
        $day = $version === null ? null
            : DB::table('itinerary_days')->where('itinerary_version_id', $version->id)->whereDate('itinerary_date', $date)->first();
        $details = $version === null ? [] : json_decode((string) DB::table('itinerary_versions')->where('id', $version->id)->value('algorithm_summary_json'), true) ?? [];

        return [
            'trip' => $trip,
            'current' => $current,
            'tag' => match (true) {
                $current => 'Today · Day '.$this->lifecycle->dayNumber($trip).' of '.$length,
                $until === 1 => 'Starts tomorrow',
                default => 'Starts in '.$until.' days',
            },
            'version' => $version,
            'proposed' => $version !== null && $version->status !== 'active',
            'day' => $day,
            'lines' => $day === null ? [] : $this->lines($trip, $day),
            'weather' => $this->forecast($trip, $date),
            'altitude' => $details['days'][$date]['max_altitude_m'] ?? null,
            'permits' => $details['route']['permits'] ?? $trip->trekkingRoute?->permit_notes,
        ];
    }

    /**
     * Trips whose dates clash, told from the trip that clashes with the most others.
     *
     * @param  Collection<int, Trip>  $trips
     * @return array{count: int, trip: Trip, other: Trip}|null
     */
    public function overlap(Collection $trips): ?array
    {
        $clashes = $trips->mapWithKeys(fn (Trip $trip) => [$trip->id => $trips->filter(fn (Trip $other) => $other->id !== $trip->id
            && $other->start_date->lte($trip->end_date) && $other->end_date->gte($trip->start_date))]);
        $most = $clashes->sortByDesc(fn ($others) => $others->count())->first();
        if ($most === null || $most->isEmpty()) {
            return null;
        }

        return ['count' => $most->count() + 1, 'trip' => $trips->firstWhere('id', $clashes->search($most, true)), 'other' => $most->first()];
    }

    /**
     * Shared expenses that tripmates still have to settle.
     *
     * @return array{amounts: array<int, string>, trips: Collection<int, Trip>}|null
     */
    public function outstanding(User $user): ?array
    {
        $trips = Trip::whereNull('archived_at')->whereIn('id', ExpenseRecord::select('trip_id'))
            ->where(fn ($query) => $query->where('user_id', $user->id)
                ->orWhereHas('expenseMembers', fn ($members) => $members->where('user_id', $user->id)->where('status', 'accepted')))
            ->with('user')->get();
        $sums = [];
        $open = $trips->filter(function (Trip $trip) use (&$sums) {
            $owed = $this->expenses->outstanding($this->expenses->ledger($trip)['balances']);
            foreach ($owed as $currency => $amount) {
                $sums[$currency] = ($sums[$currency] ?? 0) + $amount;
            }

            return $owed !== [];
        })->values();

        return $open->isEmpty() ? null : [
            'amounts' => array_map(fn ($amount, $currency) => ExpenseMoney::display($amount, $currency), $sums, array_keys($sums)),
            'trips' => $open,
        ];
    }

    /** @return Collection<int, array{title: string, detail: string, url: ?string, image: ?string}> the newest saved places and packages */
    public function saved(User $user, int $limit): Collection
    {
        $packages = TravelPackage::with('primaryImage')
            ->join('travel_package_activity as activity', 'activity.travel_package_id', '=', 'travel_packages.id')
            ->where('activity.user_id', $user->id)->whereNotNull('activity.saved_at')
            ->orderByDesc('activity.saved_at')->limit($limit)->get(['travel_packages.*', 'activity.saved_at as kept_at'])
            ->map(fn (TravelPackage $package) => [
                'title' => $package->name, 'detail' => 'Package', 'at' => (string) $package->kept_at,
                'url' => $package->is_published && $package->isReviewed() ? route('packages.show', $package) : null,
                'image' => $package->primaryImage?->thumbnail_url ?? $package->primaryImage?->image_url,
            ]);
        $places = $user->savedPlaces()->with(['destination', 'media'])->orderByPivot('created_at', 'desc')->limit($limit)->get()
            ->map(fn (Attraction $place) => [
                'title' => $place->name, 'detail' => $place->destination?->name ?? 'Place', 'at' => (string) $place->pivot->created_at,
                'url' => $place->is_active && $place->destination?->is_active ? route('geographic.places.show', $place) : null,
                'image' => $place->photoUrl(),
            ]);

        return $packages->toBase()->concat($places)->sortByDesc('at')->take($limit)->values();
    }

    /** @return array<int, array{time: ?string, text: string, leg: bool}> */
    private function lines(Trip $trip, object $day): array
    {
        $stops = DB::table('itinerary_stops')->where('itinerary_day_id', $day->id)
            ->whereIn('stop_type', $trip->isTrekking() ? ['trek_stage', 'attraction', 'custom'] : ['attraction', 'custom'])
            ->orderBy('stop_order')->get();
        $addresses = [$trip->start_location_text, $trip->end_location_text];
        $lines = [];
        foreach ($stops->take(self::SHOWN_STOPS) as $stop) {
            if ($stop->stop_type === 'trek_stage' && (float) $stop->travel_from_previous_minutes > 0) {
                $hours = round($stop->travel_from_previous_minutes / 60, 1);
                $lines[] = ['time' => null, 'leg' => true, 'text' => "Walk about {$hours} h · ".round((float) $stop->travel_distance_from_previous_km, 1).' km'];
            }
            $lines[] = ['leg' => false, 'text' => (string) ShortAddress::within($stop->title_override, $addresses),
                'time' => $stop->planned_arrival === null ? null : CarbonImmutable::parse($stop->planned_arrival, 'UTC')->setTimezone($trip->timezone)->format('H:i')];
        }
        if (($more = $stops->count() - self::SHOWN_STOPS) > 0) {
            $lines[] = ['time' => null, 'leg' => false, 'text' => '+ '.$more.' more'];
        }

        return $lines;
    }

    /** @return array{max: float, min: float, rain: int, rating: array<string, mixed>}|null */
    private function forecast(Trip $trip, string $date): ?array
    {
        $place = $trip->primaryDestination ?? $trip->destinations->first();
        if ($place?->latitude === null || $place->longitude === null) {
            return null;
        }
        $day = $this->weather->forecast((float) $place->latitude, (float) $place->longitude)[$date] ?? null;

        return $day === null ? null : ['max' => $day['max'], 'min' => $day['min'], 'rain' => $day['rain'], 'rating' => $this->weather->rate($day)];
    }
}
