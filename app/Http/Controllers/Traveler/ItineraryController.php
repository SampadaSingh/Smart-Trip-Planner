<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Models\Attraction;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryReplanning;
use App\Services\Planning\ItinerarySync;
use App\Services\VisitProgress;
use App\Support\ShortAddress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ItineraryController extends Controller
{
    public function store(Request $request, Trip $trip, ItineraryGenerationRuns $runs)
    {
        Gate::authorize('update', $trip);
        abort_unless(Schema::hasTable('generation_runs'), 503, 'Itinerary storage is unavailable.');
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'generation_head' => ['nullable', 'integer', 'min:1'],
        ]);
        $run = $runs->request($request->user(), $trip, $data['input_revision'], $data['idempotency_key'], $data['generation_head'] ?? null);

        // The trip page asks for JSON and shows progress itself; without JavaScript the run address still works.
        return $request->expectsJson()
            ? response()->json($this->status($trip, $run), 202)->header('Cache-Control', 'no-store')
            : redirect()->route('traveler.itineraries.run', [$trip, $run]);
    }

    public function run(Request $request, Trip $trip, int $run)
    {
        Gate::authorize('view', $trip);
        $run = GenerationRun::where('trip_id', $trip->id)->whereKey($run)->firstOrFail();
        $runs = app(ItineraryGenerationRuns::class);
        if ($run->isPending()) {
            // Whoever is waiting also keeps the run moving: a lost job or a stopped worker is noticed here.
            $run = $runs->recover($run);
        }
        if ($request->expectsJson()) {
            return response()->json($this->status($trip, $run))->header('Cache-Control', 'no-store');
        }
        if ($run->isPending()) {
            // There is no waiting page: progress is shown over the trip itself.
            return redirect()->to(route('traveler.trips.show', $trip).'#trip-itinerary');
        }
        $version = $run->result_version_id === null ? null : $this->versionQuery($trip)->where('id', $run->result_version_id)->first();

        return $this->page($trip, $run, $version);
    }

    public function cancel(Request $request, Trip $trip, int $run, ItineraryGenerationRuns $runs)
    {
        Gate::authorize('update', $trip);
        $run = $runs->cancel($request->user(), $trip, $run);
        if ($request->expectsJson()) {
            return response()->json($this->status($trip, $run));
        }

        return redirect()->route('traveler.itineraries.run', [$trip, $run]);
    }

    public function show(Trip $trip, int $version)
    {
        Gate::authorize('view', $trip);
        $version = $this->versionQuery($trip)->where('id', $version)->first();
        abort_if($version === null, 404);
        $run = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $version->id)->first();

        return $this->page($trip, $run, $version);
    }

    /**
     * Print-friendly saved itinerary for both trip types. The browser's Print dialog saves it as a PDF,
     * so no PDF library is needed; the page carries its own print styles, page breaks and page numbers.
     */
    public function print(Trip $trip, int $version)
    {
        Gate::authorize('view', $trip);
        $version = $this->versionQuery($trip)->where('id', $version)->first();
        abort_if($version === null, 404);
        $run = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $version->id)->first();
        $data = $this->versionData($trip, $run, $version);
        $trip->loadMissing(['destinations', 'primaryDestination', 'trekkingRoute']);

        return response()->view('traveler.trips.itinerary-print', $data + ['trip' => $trip, 'run' => $run, 'version' => $version])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * The current places laid out on calendar weeks, with one day listed below. Changes saved after the
     * active itinerary show straight away, and places removed from the trip's list drop off.
     */
    public function calendar(Request $request, Trip $trip, int $version)
    {
        Gate::authorize('view', $trip);
        $version = $this->versionQuery($trip)->where('id', $version)->first();
        abort_if($version === null, 404);
        $active = null;
        if ($version->status === 'active') {
            $newer = $this->versionQuery($trip)->where('status', 'draft')->where('version_number', '>', $version->version_number)
                ->orderByDesc('version_number')->first();
            [$active, $version] = $newer ? [$version, $newer] : [null, $version];
        }
        $run = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $version->id)->first();
        $data = $this->versionData($trip, $run, $version);
        if ($active !== null) {
            // Progress is recorded on the active itinerary, so show it on the same places in the newer plan.
            $done = $this->versionData($trip, null, $active);
            $recorded = $done['stops']->flatten(1)->whereNotNull('attraction_id')->keyBy('attraction_id');
            foreach ($data['stops']->flatten(1) as $stop) {
                if ($old = $recorded->get($stop->attraction_id)) {
                    $stop->status = $old->status;
                    if ($visit = $done['visits']->get($old->id)) {
                        $data['visits']->put($stop->id, $visit);
                    }
                }
            }
        }
        // Places the traveller had picked when this plan was made and has since taken off the trip's list.
        $picked = collect($run?->input_snapshot['attractions'] ?? [])->where('chosen', true)->pluck('id');
        $removed = $picked->diff($trip->attractions()->wherePivot('is_selected', true)->pluck('attractions.id'));
        $data['stops'] = $data['stops']->map(fn ($stops) => $stops->reject(fn ($stop) => $removed->contains($stop->attraction_id)));
        $days = $data['days']->keyBy(fn ($day) => substr($day->itinerary_date, 0, 10));
        abort_if($days->isEmpty(), 404);
        $selected = $request->query('date');
        $today = CarbonImmutable::now($data['timezone'])->toDateString();
        if (! is_string($selected) || ! $days->has($selected)) {
            $selected = $days->has($today) ? $today : $days->keys()->first();
        }
        $dates = [];
        $last = CarbonImmutable::parse($days->keys()->max())->endOfWeek(CarbonImmutable::SUNDAY);
        for ($date = CarbonImmutable::parse($days->keys()->min())->startOfWeek(CarbonImmutable::MONDAY); $date->lte($last); $date = $date->addDay()) {
            $dates[] = $date;
        }

        return view('traveler.trips.itinerary-calendar', ['trip' => $trip, 'version' => $version, 'days' => $days, 'dates' => $dates,
            'selected' => $selected, 'today' => $today, 'unactivated' => $active !== null] + $data);
    }

    public function activate(Request $request, Trip $trip, int $version, ItineraryGenerationRuns $runs)
    {
        Gate::authorize('update', $trip);
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'expected_active' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $runs->activate($request->user(), $trip, $version, $data['input_revision'], $data['expected_active']);

        return redirect()->route('traveler.itineraries.show', [$trip, $version])->with('status', 'Itinerary activated.');
    }

    public function edit(Request $request, Trip $trip, int $version, ItineraryGenerationRuns $runs)
    {
        Gate::authorize('update', $trip);
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'generation_head' => ['present', 'nullable', 'integer', 'min:1'],
            'orders' => ['required', 'array', 'min:1', 'max:'.config('planner.max_days')],
            'orders.*' => ['present', 'array', 'max:12'],
            'orders.*.*' => ['required', 'string', 'regex:/^place-[1-9][0-9]*$/'],
            'removed' => ['sometimes', 'array', 'max:'.config('planner.max_candidates')],
            'removed.*' => ['string', 'regex:/^place-[1-9][0-9]*$/'],
            'locks' => ['sometimes', 'array', 'max:'.config('planner.max_candidates')],
            'locks.*' => ['nullable', 'date_format:H:i'],
            'durations' => ['sometimes', 'array', 'max:'.config('planner.max_candidates')],
            'durations.*' => ['required', 'integer', 'between:1,2880'],
            'day_starts' => ['sometimes', 'array', 'max:'.config('planner.max_days')],
            'day_starts.*' => ['required', 'date_format:H:i'],
            'optimize_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        // Validation puts days without visits first. The planner needs the dates as they were sent.
        $data['orders'] = array_replace(array_intersect_key($request->input('orders'), $data['orders']), $data['orders']);
        $proposal = $runs->edit($request->user(), $trip, $version, (int) $data['input_revision'],
            isset($data['generation_head']) ? (int) $data['generation_head'] : null,
            $data['orders'], $data['removed'] ?? [], $data['locks'] ?? [], $data['optimize_date'] ?? null,
            null, null, $data['durations'] ?? [], $data['day_starts'] ?? []);

        return response()->json(['url' => route('traveler.itineraries.show', [$trip, $proposal]), 'version_id' => $proposal]);
    }

    public function add(Request $request, Trip $trip, int $version, ItineraryGenerationRuns $runs)
    {
        Gate::authorize('update', $trip);
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'generation_head' => ['present', 'nullable', 'integer', 'min:1'],
            'attraction_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $proposal = $runs->edit($request->user(), $trip, $version, (int) $data['input_revision'],
            isset($data['generation_head']) ? (int) $data['generation_head'] : null,
            null, [], [], null, (int) $data['attraction_id'], $data['date']);

        return redirect()->route('traveler.itineraries.show', [$trip, $proposal])->with('status', 'Attraction added to a new proposal. Activate it when ready.');
    }

    /** Brings the active itinerary up to date with the trip's Saved choices. The itinerary page calls this itself. */
    public function sync(Request $request, Trip $trip, ItinerarySync $sync)
    {
        Gate::authorize('update', $trip);
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'generation_head' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $result = $sync->apply($request->user(), $trip, (int) $data['input_revision'],
            isset($data['generation_head']) ? (int) $data['generation_head'] : null);
        $version = $result['version'] ?? $this->versionQuery($trip)->where('status', 'active')->value('id');
        if ($version === null) {
            return redirect()->route('traveler.trips.show', $trip);
        }
        $count = fn (array $ids, string $verb) => $ids ? count($ids).(count($ids) === 1 ? ' place ' : ' places ').$verb.'.' : null;
        $message = $result === null ? null : (implode(' ', array_filter([$count($result['added'], 'added'), $count($result['removed'], 'removed'),
            $count(array_keys($result['unplaced']), 'could not fit')])) ?: 'Your itinerary is up to date.');

        return redirect()->route('traveler.itineraries.show', [$trip, $version])->with('status', $message);
    }

    /** A reported disruption: proposes a revised plan for the rest of the trip. */
    public function replan(Request $request, Trip $trip, int $version, ItineraryReplanning $replanning)
    {
        Gate::authorize('update', $trip);
        // The one-step buttons on a visit send no time: it is the moment they are pressed.
        if (! $request->filled('time') && in_array($trip->timezone, timezone_identifiers_list(), true)) {
            $request->merge(['time' => now($trip->timezone)->format('H:i')]);
        }
        $data = $request->validate([
            'input_revision' => ['required', 'integer', 'min:1'],
            'generation_head' => ['present', 'nullable', 'integer', 'min:1'],
            'type' => ['required', Rule::in(array_keys(ItineraryReplanning::TYPES))],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'minutes' => ['nullable', 'required_if:type,delay,extra_visit_time', 'integer', Rule::when($request->input('type') === 'extra_visit_time', ['between:0,1440'], ['between:1,1440'])],
            'stop' => ['nullable', 'required_if:type,closure,skip', 'string', 'regex:/^place-[1-9][0-9]*$/'],
            'location' => ['nullable', 'string', 'regex:/^place-[1-9][0-9]*$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['minutes.required_if' => 'Enter how many minutes you lost.', 'stop.required_if' => 'Choose the place.']);
        $proposal = $replanning->propose($request->user(), $trip, $version, (int) $data['input_revision'],
            isset($data['generation_head']) ? (int) $data['generation_head'] : null, $data);

        return redirect()->route('traveler.itineraries.show', [$trip, $proposal])
            ->with('status', 'Revised plan ready. Compare it below, then activate it or keep your current one.');
    }

    /** Marks one visit of the active itinerary as started, done, skipped or not yet. */
    public function progress(Request $request, Trip $trip, int $version, int $stop, VisitProgress $progress)
    {
        Gate::authorize('recordVisits', $trip);
        $version = $this->versionQuery($trip)->where('id', $version)->first();
        abort_if($version === null, 404);
        abort_unless($version->status === 'active', 409, 'Only the active itinerary records visits.');
        $row = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $version->id)->where('stop.id', $stop)->whereIn('stop.stop_type', ['attraction', 'trek_stage'])
            ->select('stop.id', 'day.id as day_id', 'day.itinerary_date')->first();
        abort_if($row === null, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(VisitProgress::STATUSES)],
            'actual_start' => ['nullable', 'date_format:H:i'],
            'actual_end' => ['nullable', 'date_format:H:i'],
        ]);
        $run = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $version->id)->first();
        $progress->record($request->user(), $row, substr($row->itinerary_date, 0, 10), $run?->input_snapshot['timezone'] ?? $trip->timezone,
            $data['status'], $data['actual_start'] ?? null, $data['actual_end'] ?? null);

        return redirect()->route('traveler.itineraries.show', [$trip, $version->id, 'day' => $row->day_id])->with('status', 'Visit updated.');
    }

    private function page(Trip $trip, ?GenerationRun $run, ?object $version)
    {
        $active = $this->versionQuery($trip)->where('status', 'active')->value('id');
        $latest = GenerationRun::where('trip_id', $trip->id)->max('id');
        ['days' => $days, 'stops' => $stops, 'routes' => $routes, 'estimates' => $estimates, 'totals' => $totals, 'timezone' => $timezone,
            'time' => $time, 'attractions' => $attractions, 'presentation' => $presentation, 'visits' => $visits, 'short' => $short,
            'arrivals' => $arrivals, 'distance' => $distance] = $this->versionData($trip, $run, $version);
        $describe = fn (array $issue) => $this->describe($issue, $run?->input_snapshot ?? []);
        $destinationIds = $trip->destinations()->pluck('destinations.id')->push($trip->destination_id)->filter();
        $explore = $version === null ? collect() : app(GeographicCatalogService::class)->query([])
            ->whereIn('destination_id', $destinationIds)->orderByDesc('quality_score')->orderBy('id')->limit(100)->get();

        $sync = $version?->status === 'active' && Gate::allows('update', $trip) && app(ItinerarySync::class)->pending($trip) !== null;

        return view('traveler.trips.itinerary', compact('trip', 'run', 'version', 'active', 'latest',
            'days', 'stops', 'routes', 'estimates', 'totals', 'timezone', 'time', 'describe', 'attractions', 'explore', 'presentation', 'visits', 'short', 'arrivals', 'distance') + [
                'sync' => $sync,
                'comparison' => $version?->status !== 'draft' ? null : app(ItineraryReplanning::class)->compare($trip, $version),
                'disruptions' => DB::table('trip_disruptions as report')->leftJoin('itinerary_stops as stop', 'stop.id', '=', 'report.affected_stop_id')
                    ->where('report.trip_id', $trip->id)->orderByDesc('report.id')->limit(20)
                    ->get(['report.*', 'stop.title_override as place']),
                'missing' => $version === null || $sync ? [] : $this->missingChoices($trip, $run, $presentation),
            ]);
    }

    /** What the progress window needs to know about one request, in words meant for the traveller. */
    private function status(Trip $trip, GenerationRun $run): array
    {
        $runs = app(ItineraryGenerationRuns::class);

        return [
            'id' => $run->id, 'status' => $run->status, 'stage' => $run->stageLabel(), 'notice' => $runs->notice($run),
            'step' => match ($run->stage) {
                'selecting_activities' => 1, 'scheduling' => 2, 'validating', 'saving' => 3, default => 0
            },
            'stalled' => $runs->stalled($run), 'finished' => ! $run->isPending(),
            'current' => $run->input_revision === $trip->input_revision,
            'url' => $run->result_version_id === null ? null : route('traveler.itineraries.show', [$trip, $run->result_version_id]),
            'message' => $this->failure($run),
            'status_url' => route('traveler.itineraries.run', [$trip, $run]),
            'cancel_url' => route('traveler.itineraries.cancel', [$trip, $run]),
        ];
    }

    private function failure(GenerationRun $run): ?string
    {
        if ($run->status === GenerationRun::CANCELLED) {
            return 'This request was cancelled.';
        }
        if ($run->status !== GenerationRun::FAILED) {
            return null;
        }
        if ($run->isInfeasible()) {
            $reasons = array_map(fn ($issue) => $this->describe($issue, $run->input_snapshot ?? []), array_slice($run->diagnostics['reasons'] ?? [], 0, 2));

            return trim('We could not fit a plan into these trip settings. '.implode(' ', $reasons));
        }

        return match ($run->failure_reason) {
            'revision_changed' => 'Your trip changed while we were planning.',
            'provider_unavailable' => 'The road service did not respond. Your trip is saved.',
            default => 'We could not finish your itinerary this time. Your trip is saved.',
        };
    }

    /** @return array<string, string> Saved choices an up-to-date itinerary does not visit, with the reason. */
    private function missingChoices(Trip $trip, ?GenerationRun $run, array $summary): array
    {
        if ($run === null || $run->input_revision !== $trip->input_revision || ($summary['kind'] ?? null) === 'trek') {
            return [];
        }
        $visited = [];
        foreach ($summary['timeline'] ?? [] as $events) {
            foreach ($events as $event) {
                if ($event['type'] === 'visit') {
                    $visited[] = $event['id'];
                }
            }
        }
        $reasons = $summary['unplaced'] ?? [];
        foreach ($run->diagnostics['omissions'] ?? [] as $omission) {
            if (isset($omission['visit'])) {
                $reasons[$omission['visit']] ??= $this->describe(array_diff_key($omission, ['visit' => true]), $run->input_snapshot);
            }
        }
        $missing = [];
        foreach (array_diff(app(ItinerarySync::class)->selected($run->input_snapshot), $visited) as $id) {
            $missing[$run->input_snapshot['attractions'][$id]['label']] = $reasons[$id]
                ?? (in_array($id, $summary['removed_by_you'] ?? [], true) ? 'You removed it from this itinerary.' : 'It is not scheduled.');
        }

        return $missing;
    }

    /** Saved days, stops, legs and estimates of one itinerary version, shared by the workspace and the print view. */
    private function versionData(Trip $trip, ?GenerationRun $run, ?object $version): array
    {
        $days = $stops = $routes = $estimates = $totals = collect();
        if ($version !== null) {
            $days = DB::table('itinerary_days')->where('itinerary_version_id', $version->id)->orderBy('day_number')->get();
            $stops = DB::table('itinerary_stops')->whereIn('itinerary_day_id', $days->pluck('id'))->orderBy('stop_order')->get()->groupBy('itinerary_day_id');
            $routes = DB::table('itinerary_route_segments as leg')->where('leg.itinerary_version_id', $version->id)
                ->join('itinerary_stops as origin', 'origin.id', '=', 'leg.from_stop_id')
                ->join('itinerary_stops as target', 'target.id', '=', 'leg.to_stop_id')
                ->select('leg.*', 'origin.itinerary_day_id', 'origin.title_override as origin', 'target.title_override as target')
                ->orderBy('target.stop_order')->get()->groupBy('itinerary_day_id');
            $estimates = DB::table('expense_estimates')->where('itinerary_version_id', $version->id)->orderBy('id')->get();
            $totals = $estimates->groupBy('category')->map(fn ($lines) => $lines->sum('total_cost'));
        }
        $timezone = $run?->input_snapshot['timezone'] ?? $trip->timezone;
        $time = function (?string $value, string $date) use ($timezone) {
            $local = $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone);

            return $local?->format($local->toDateString() === $date ? 'H:i' : 'M j, H:i') ?? '—';
        };
        $attractions = Attraction::with(['category', 'destination'])->whereIn('id', $stops->flatten(1)->pluck('attraction_id')->filter())->get()->keyBy('id');
        $visits = DB::table('visit_records')->whereIn('itinerary_stop_id', $stops->flatten(1)->pluck('id'))->where('is_simulated', false)
            ->orderBy('id')->get()->keyBy('itinerary_stop_id');
        $presentation = $version === null ? [] : json_decode($version->algorithm_summary_json ?? '{}', true);

        // Start and end are shown short; the saved labels keep the full address.
        $addresses = [$trip->start_location_text, $trip->end_location_text,
            $run?->input_snapshot['points']['start']['label'] ?? null, $run?->input_snapshot['points']['finish']['label'] ?? null];
        $short = fn (?string $text) => ShortAddress::within($text, $addresses);

        $arrivals = $this->arrivals($days, $stops, $routes, $presentation);
        // A total that mixes measured and estimated legs says how much of it is estimated.
        $distance = function ($legs): string {
            $estimated = $legs->where('route_status', '!=', 'available');
            $km = function ($legs): string {
                $sum = (float) $legs->sum('distance_km');

                return round($sum, $sum < 1 ? 2 : ($sum < 100 ? 1 : 0)).' km';
            };

            return $km($legs).match (true) {
                $legs->isEmpty() => ' travel',
                $estimated->count() === $legs->count() => ' estimated',
                $estimated->isNotEmpty() => ' ('.$km($estimated).' estimated)',
                $legs->every(fn ($leg) => $leg->routing_provider === 'osrm_foot') => ' on mapped paths',
                default => ' by road',
            };
        };

        return compact('days', 'stops', 'routes', 'estimates', 'totals', 'timezone', 'time', 'attractions', 'presentation', 'visits', 'short', 'arrivals', 'distance');
    }

    /**
     * The journey to show in front of each stop, by stop. A journey is saved on the visit it leads to, but waiting or a
     * meal between arriving and that visit comes after the journey, so it is shown in front of those.
     *
     * @return array<int, object>
     */
    private function arrivals($days, $stops, $routes, array $presentation): array
    {
        $arrivals = [];
        foreach ($days as $day) {
            $legs = collect($routes->get($day->id, []))->keyBy('to_stop_id');
            $ends = array_column(array_filter($presentation['timeline'][substr($day->itinerary_date, 0, 10)] ?? [], fn ($event) => $event['type'] === 'travel'), 'end');
            $list = collect($stops->get($day->id, []))->values();
            foreach ($list as $index => $stop) {
                if (! $leg = $legs->get($stop->id)) {
                    continue;
                }
                $at = $index;
                $begins = fn (object $stop) => CarbonImmutable::parse($stop->planned_arrival, 'UTC')->getTimestamp();
                $arrived = max([0, ...array_filter($ends, fn ($end) => $end <= $begins($stop))]);
                while ($arrived > 0 && in_array($stop->stop_type, ['attraction', 'custom'], true) && $at > 0
                    && in_array($list[$at - 1]->stop_type, ['rest', 'meal'], true) && $begins($list[$at - 1]) >= $arrived) {
                    $at--;
                }
                $arrivals[$list[$at]->id] = $leg;
            }
        }

        return $arrivals;
    }

    private function versionQuery(Trip $trip)
    {
        return DB::table('itinerary_versions')->where('trip_id', $trip->id);
    }

    private function describe(array $issue, array $input): string
    {
        $messages = [
            'no_time_at_destination' => 'The journey there and back leaves no time at the destination within your daily hours. Leave earlier, return later, add a day or choose faster transport.',
            'unsupported_road_matrix' => 'The provider could not connect the selected locations by supported roads.',
            'overnight_coordinates' => 'An overnight routing point needs destination coordinates.',
            'optional_budget' => 'The visit was left out by the admission-budget selection.',
            'reserve_exceeds_budget' => 'Mandatory admission and the minimum priced travel reserve exceed the budget.',
            'unknown_cost' => isset($issue['from'])
                ? 'This road leg has no usable reviewed fare for the itinerary date and party.'
                : 'A required cost could not be established.',
            'required_destination' => 'The itinerary could not cover this destination.',
            'opening_window' => 'The visit did not fit a reviewed opening interval.',
            'unknown_opening_hours' => 'Reviewed opening hours could not be established for this date.',
            'unreachable_leg' => 'The provider found no supported directed road connection.',
            'unknown_leg' => 'No directed road evidence was available for this leg.',
            'budget_exceeded' => 'The planned admissions and road fares exceed the budget.',
            'must_visit_budget' => 'The remaining trip budget does not cover this must-visit place.',
            'daily_visit_limit' => 'Every suitable day already has the most visits your pace allows.',
            'segment_capacity' => 'More places were chosen than can be compared for this part of the trip.',
            'planning_limit' => 'The planner reached its search limit before finding room for this place.',
            'break_window' => 'The visit would leave no time for the daily rest break.',
            'break_missing' => 'The visit would leave no time for the daily rest break.',
            'locked_visit_date' => 'The place is fixed to another date.',
            'removed_by_you' => 'You removed it from an earlier itinerary. To bring it back, make it a must-visit or add it to a date from Explore.',
            'schedule_repair' => 'A better match for your trip took its place.',
            'visit_outside_day' => 'The visit did not fit the daily planning window.',
            'travel_outside_day' => 'The travel did not fit the daily planning window.',
            'day_capacity' => 'The route or visits do not fit the available time.',
            'no_compatible_day' => 'No compatible day had room for this visit.',
            'required_visit_missing' => 'A mandatory visit could not be scheduled.',
            'provider_retry' => 'Road routing is temporarily unavailable. Another attempt is queued.',
            'provider_unavailable' => 'Road routing failed after three attempts. You can try again.',
            'attempts_exhausted' => 'The worker reached its attempt limit. You can try again.',
            'queue_timeout' => 'The planner was not running, so your request was not started. Your trip is saved. You can try again.',
            'generation_timeout' => 'Planning took too long and was stopped. You can try again, or shorten the trip.',
            'cancelled' => 'You cancelled this request.',
            'superseded' => 'A newer request for this trip replaced this one.',
            'generation_error' => 'Generation could not finish safely. You can try again.',
            'revision_changed' => 'The draft changed during generation. Generate again from the current trip settings.',
            'engine_revision_changed' => 'The planning engine changed while this run was queued. Generate again with the current version.',
        ];
        $labels = [];
        if (isset($issue['day'])) {
            $labels[] = $issue['day'];
        }
        if (isset($issue['visit'])) {
            $labels[] = $input['attractions'][$issue['visit']]['label'] ?? $issue['visit'];
        }
        if (isset($issue['destination'])) {
            $labels[] = $input['destinations'][$issue['destination']]['label'] ?? $issue['destination'];
        }
        if (isset($issue['from'], $issue['to'])) {
            $points = $input['points'] ?? [];
            $label = fn ($id) => in_array($id, ['start', 'finish'], true) ? ShortAddress::from($points[$id]['label'] ?? $id)
                : $points[$id]['label'] ?? $input['destinations'][$id]['label'] ?? $id;
            $labels[] = $label($issue['from']).' → '.$label($issue['to']);
        }
        $code = $issue['code'];
        if (in_array($code, ['must_visit_budget', 'optional_budget', 'budget_exceeded'], true) && isset($issue['required'], $issue['available'], $input['currency'])) {
            $money = fn (int $minor) => $input['currency'].' '.number_format($minor / 100, 2);
            $amounts = ' Needs '.$money($issue['required']).'; available '.$money(max(0, $issue['available'])).'.';
        }

        return ($labels ? implode(' · ', $labels).' — ' : '').($issue['message'] ?? $messages[$code] ?? ucfirst(str_replace('_', ' ', $code)).'.').($amounts ?? '');
    }
}
