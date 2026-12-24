<?php

namespace App\Services\Planning;

use App\Algorithms\ScheduleOptimizer;
use App\Jobs\GenerateItinerary;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\GeographicException;
use App\Services\TripLifecycle;
use App\Services\VisitProgress;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ItineraryGenerationRuns
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private ItineraryInput $inputs, private ItineraryProposalWriter $writer,
        private SegmentTravelMatrix $travel, private ScheduleOptimizer $scheduler, private PlannerWorker $worker) {}

    /** Revalidate a complete proposed visit set before atomically writing a draft version. */
    public function edit(User $actor, Trip $trip, int $sourceId, int $revision, ?int $head,
        ?array $requestedOrders, array $removed, array $requestedLocks, ?string $optimizeDate = null,
        ?int $addAttraction = null, ?string $addDate = null, array $requestedDurations = [], array $requestedDayStarts = []): int
    {
        Gate::forUser($actor)->authorize('update', $trip);
        $this->requireRevision($trip, $revision);
        abort_unless(GenerationRun::where('trip_id', $trip->id)->max('id') === $head, 409,
            'A newer itinerary run exists. Reload before saving edits.');
        $source = DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('id', $sourceId)->first();
        abort_if($source === null, 404);
        abort_unless(in_array($source->status, ['active', 'draft'], true), 409, 'This itinerary is no longer editable. Reload it.');
        $summary = json_decode($source->algorithm_summary_json, true, 512, JSON_THROW_ON_ERROR);
        abort_if(($summary['kind'] ?? null) === 'trek', 409, 'Trek plans follow their route stages. Change the trip settings and generate again instead.');
        abort_unless(($summary['input_revision'] ?? null) === $revision, 409,
            'This proposal belongs to an earlier trip revision. Reload the trip.');
        $sourceOrders = [];
        foreach ($summary['timeline'] ?? [] as $date => $events) {
            $sourceOrders[$date] = array_values(array_map(fn ($event) => $event['id'],
                array_filter($events, fn ($event) => $event['type'] === 'visit')));
        }
        abort_unless($sourceOrders && isset($summary['days'], $summary['points']), 409, 'The itinerary has no editable planning evidence.');
        $sourceIds = array_merge(...array_values($sourceOrders));
        if ($addAttraction !== null) {
            $id = 'place-'.$addAttraction;
            $requestedOrders = $sourceOrders;
            $this->editAssert(isset($requestedOrders[$addDate ?? '']), 'Choose a date in this itinerary.');
            $this->editAssert(! in_array($id, $sourceIds, true), 'This attraction is already in the itinerary.');
            $requestedOrders[$addDate][] = $id;
        }
        $this->editAssert(is_array($requestedOrders) && array_keys($requestedOrders) === array_keys($sourceOrders), 'Submit every itinerary day in date order.');
        $newIds = [];
        foreach ($requestedOrders as $date => $ids) {
            $this->editAssert(is_array($ids) && array_is_list($ids) && count($ids) <= 12, "Day {$date} supports at most 12 visits.");
            foreach ($ids as $id) {
                $this->editAssert(is_string($id) && preg_match('/^place-[1-9][0-9]*$/', $id) && ! in_array($id, $newIds, true), 'A visit ID is invalid or repeated.');
                $newIds[] = $id;
            }
        }
        $this->editAssert(! $sourceIds || count($newIds) > 0, 'Keep at least one attraction in the itinerary.');
        $this->editAssert(count($removed) === count(array_unique($removed)) && ! array_diff($removed, $sourceIds), 'Only existing optional visits can be removed.');
        $this->editAssert(! array_diff($sourceIds, array_merge($newIds, $removed)) && ! array_intersect($removed, $newIds), 'Every saved visit must remain or be explicitly removed.');
        $this->editAssert(! array_diff($newIds, array_merge($sourceIds, $addAttraction === null ? [] : ['place-'.$addAttraction])), 'Add new attractions through Explore.');
        $this->editAssert($optimizeDate === null || isset($requestedOrders[$optimizeDate]), 'Choose a day to optimize.');
        $this->editAssert(! array_diff(array_keys($requestedLocks), $newIds), 'A time lock refers to an unknown visit.');
        $this->editAssert(! array_diff(array_keys($requestedDurations), $newIds), 'A visit duration refers to an unknown visit.');
        $this->editAssert(! array_diff(array_keys($requestedDayStarts), array_keys($sourceOrders)), 'A day start refers to an unknown date.');

        $statuses = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $sourceId)->whereNotNull('stop.attraction_id')
            ->get(['stop.attraction_id', 'stop.is_optional', 'stop.status'])->keyBy('attraction_id');
        foreach ($removed as $id) {
            $this->editAssert((bool) ($statuses[(int) substr($id, 6)]->is_optional ?? false), "{$id} is mandatory and cannot be removed.");
        }
        $input = $this->inputs->capture($trip, array_map(fn ($id) => (int) substr($id, 6), $newIds));
        $this->editAssert($input['revision'] === $revision, 'The trip changed. Reload it before editing.');
        $points = array_replace($summary['points'], $input['points']);
        $days = $summary['days'];
        // Settings of a visit that leaves the plan leave with it.
        $durations = array_intersect_key(array_replace($summary['visit_durations'] ?? [], $requestedDurations), array_fill_keys($newIds, true));
        foreach ($durations as $id => $minutes) {
            $this->editAssert(in_array($id, $newIds, true) && is_int($minutes) && $minutes >= 1 && $minutes <= 2880,
                'Visit duration must be between 1 and 2880 minutes.');
        }
        $zone = new DateTimeZone($input['timezone']);
        foreach ($requestedDayStarts as $date => $startTime) {
            if ($startTime === $days[$date]['start']) {
                // The page sends every day. A travel day may already start before the usual hours.
                continue;
            }
            $this->editAssert(is_string($startTime) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $startTime), 'Choose a valid day start time.');
            $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$startTime, $zone);
            $this->editAssert($instant !== false && $instant->format('Y-m-d H:i') === $date.' '.$startTime
                && $startTime >= $input['days'][$date]['start'], 'The day start must be within the saved trip availability.');
            foreach ($days[$date]['breaks'] ?? [] as &$break) {
                $this->editAssert($break['latest'] > $startTime, 'The day would start too late for its required break.');
                $break['earliest'] = max($break['earliest'], $startTime);
            }
            unset($break);
            $days[$date]['start'] = $startTime;
        }
        $vias = array_column($days, 'via');
        $needed = array_unique(array_merge($newIds, array_column($days, 'origin'), array_column($days, 'endpoint'),
            array_column($vias, 'from'), array_column($vias, 'to'),
            ...array_map(fn ($day) => array_column($day['breaks'] ?? [], 'location'), array_values($days))));
        $points = array_intersect_key($points, array_fill_keys(array_filter($needed), true));
        foreach ($newIds as $id) {
            $place = $input['attractions'][$id] ?? null;
            $this->editAssert($place !== null && ! $place['issues'], ($place['label'] ?? $id).' lacks reviewed planning evidence. '.implode(' ', $place['issues'] ?? []));
        }
        try {
            [$matrix, $evidence] = $this->travel->forOrders($input, $points, $days, $requestedOrders);
        } catch (GeographicException $exception) {
            throw ValidationException::withMessages(['edits' => 'Current travel calculation is unavailable: '.$exception->getMessage().' No proposal was saved.']);
        }
        $locks = array_intersect_key(array_replace($summary['locks'] ?? [], $requestedLocks), array_fill_keys($newIds, true));
        // A destination the saved plan already passed through without a visit does not block edits.
        $covered = array_merge([], ...array_column($summary['validation']['days'] ?? [], 'destinations')) ?: array_keys($input['destinations']);
        $constraints = ['timezone' => $input['timezone'], 'days' => $days, 'visits' => [],
            'budget_minor' => $input['budget_minor'], 'required_destinations' => array_fill_keys(array_intersect(array_keys($input['destinations']), $covered), 1),
            'location_destinations' => array_filter(array_map(fn ($point) => $point['destination'] ?? null, $points))];
        foreach ($newIds as $id) {
            $place = $input['attractions'][$id];
            $lock = $locks[$id] ?? null;
            $date = collect($requestedOrders)->search(fn ($ids) => in_array($id, $ids, true));
            if ($lock !== null) {
                $this->editAssert(is_string($lock) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $lock), "{$place['label']} needs a valid locked time.");
                $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$lock, $zone);
                $this->editAssert($instant !== false && $instant->format('Y-m-d H:i') === $date.' '.$lock, "{$place['label']} has a nonexistent local time.");
                $lock = ['date' => $date, 'start' => $instant->getTimestamp()];
            }
            $constraints['visits'][$id] = ['location' => $id, 'destination' => $place['destination'],
                'seconds' => isset($durations[$id]) ? $durations[$id] * 60 : $place['seconds'],
                'cost_minor' => $place['cost_minor'], 'hours' => $place['hours'], 'mandatory' => $place['priority'] === 'must_visit', 'lock' => $lock];
        }
        // Optimizing a day never moves a visit that has started, is done or was skipped.
        $fixed = array_filter($requestedOrders[$optimizeDate] ?? [], fn ($id) => ($statuses[(int) substr($id, 6)]->status ?? 'planned') !== 'planned');
        $plan = fn (array $constraints) => $optimizeDate === null ? $this->scheduler->withoutRepairs()->optimize($constraints, $requestedOrders, $matrix)
            : $this->scheduler->optimizeDay($constraints, $requestedOrders, $optimizeDate, $matrix, $fixed);
        $schedule = $plan($constraints);
        if ($schedule['status'] !== 'feasible') {
            // Free time and map suggestions only filled the day, so a visit the traveller wants may replace them.
            $lighter = $constraints;
            foreach ($requestedOrders as $date => $ids) {
                if ($ids !== $sourceOrders[$date]) {
                    $lighter['days'][$date]['breaks'] = array_filter($lighter['days'][$date]['breaks'], fn ($break) => ! isset($break['kind']));
                }
            }
            if ($lighter !== $constraints) {
                $retry = $plan($lighter);
                if ($retry['status'] === 'feasible') {
                    [$schedule, $constraints, $days] = [$retry, $lighter, $lighter['days']];
                }
            }
        }
        $actualIds = array_merge(...array_values($schedule['orders']));
        $this->editAssert($schedule['status'] === 'feasible' && ! $schedule['removed'] && ! array_diff($newIds, $actualIds),
            $this->editFailure($schedule['reasons'], $input));
        $validation = $this->scheduler->validate($constraints, $schedule['timeline'], $matrix);
        $this->editAssert($validation['status'] === 'feasible', $this->editFailure($validation['reasons'], $input));
        // Places left out earlier are still left out, for the same reason, unless this edit placed or removed them.
        $omissions = array_values(array_filter(GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $sourceId)->first()?->diagnostics['omissions'] ?? [],
            fn ($issue) => ! isset($issue['visit']) || (isset($input['attractions'][$issue['visit']]) && ! in_array($issue['visit'], [...$newIds, ...$removed], true))));
        $optimization = isset($schedule['optimization']) ? ['date' => $optimizeDate] + $schedule['optimization'] : null;
        $proposal = ['status' => 'succeeded', 'diagnostics' => ['reasons' => [], 'omissions' => $omissions, 'assumptions' => ['Edited visits were validated against reviewed hours, mode-specific travel and the trip budget.'],
            'coverage' => ItineraryGenerator::revisedCoverage($summary['coverage'] ?? [], $schedule['timeline'], $matrix),
            'optimized_routes' => $optimization === null ? [] : [$optimizeDate => $optimization],
            'provider' => $matrix->source, 'scheduling' => array_diff_key($schedule, array_flip(['timeline', 'days', 'orders', 'removed', 'optimization']))],
            'optimization' => $optimization,
            'timeline' => $schedule['timeline'], 'validation' => $validation, 'days' => $days, 'points' => $points,
            'matrix' => $matrix, 'matrix_evidence' => $this->travel->used($evidence, $schedule['timeline']), 'version_reason' => 'manual_edit',
            'stop_reasons' => array_intersect_key($summary['stop_reasons'] ?? [], array_flip($newIds))
                + ($addAttraction === null ? [] : ['place-'.$addAttraction => 'You added this place']),
            'stays' => $summary['stays'] ?? [], 'locks' => array_filter($locks), 'visit_durations' => $durations,
            'visit_statuses' => collect($statuses)->mapWithKeys(fn ($status, $id) => ['place-'.$id => $status->status])->all(),
            'removed_by_you' => array_values(array_diff(array_unique([...($summary['removed_by_you'] ?? []), ...$removed]), $newIds)),
            'unplaced' => array_diff_key($summary['unplaced'] ?? [], array_fill_keys($newIds, true))];

        return $this->saveRevision($actor, $trip, $revision, $head, $sourceId, $input, $proposal);
    }

    /** Atomically writes a revised copy of a saved version, as a draft or as the new active itinerary. */
    public function saveRevision(User $actor, Trip $trip, int $revision, ?int $head, int $sourceId, array $input, array $proposal, bool $activate = false): int
    {
        return DB::transaction(function () use ($actor, $trip, $revision, $head, $sourceId, $input, $proposal, $activate) {
            $locked = $this->ownedDraft($actor, $trip);
            $this->requireRevision($locked, $revision);
            $currentHead = GenerationRun::where('trip_id', $trip->id)->max('id');
            abort_unless($currentHead === $head, 409, 'A newer itinerary run exists. Reload before saving edits.');
            $source = DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('id', $sourceId)->lockForUpdate()->first();
            abort_unless($source && in_array($source->status, $activate ? ['active'] : ['active', 'draft'], true),
                409, 'The itinerary changed. Reload before saving edits.');
            // This revision is the newer intent, so a generation still waiting is dropped.
            $this->supersedePending($trip->id);
            $run = GenerationRun::create(['trip_id' => $trip->id, 'requested_by_user_id' => $actor->id,
                'input_revision' => $revision, 'idempotency_key' => (string) Str::uuid(),
                'snapshot_hash' => hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), 'input_snapshot' => $input,
                'algorithm_version' => ItineraryGenerator::REVISION, 'status' => GenerationRun::COMPLETED,
                'diagnostics' => $proposal['diagnostics'], 'finished_at' => now()]);
            $version = $this->writer->persist($run, $proposal);
            $run->forceFill(['result_version_id' => $version])->save();
            if ($activate) {
                DB::table('itinerary_versions')->where('id', $sourceId)->update(['status' => 'superseded']);
                app(VisitProgress::class)->carryOver($sourceId, $version);
                DB::table('itinerary_versions')->where('id', $version)->update(['status' => 'active']);
            }

            return $version;
        }, 3);
    }

    private function editAssert(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['edits' => $message]);
        }
    }

    private function editFailure(array $reasons, array $input): string
    {
        $reason = $reasons[0] ?? null;
        if ($reason === null) {
            return 'The requested order does not fit the trip constraints. No stops were removed.';
        }
        $label = isset($reason['visit']) ? ($input['attractions'][$reason['visit']]['label'] ?? $reason['visit']).': ' : '';
        $messages = ['opening_window' => 'The visit is closed or does not fit its reviewed opening hours.',
            'unknown_opening_hours' => 'Reviewed opening hours are unavailable.', 'locked_visit_time' => 'The locked time conflicts with travel, opening hours or the daily limit.',
            'wrong_day_destination' => 'This attraction belongs to another destination day.', 'travel_outside_day' => 'Road travel exceeds the daily time limit.',
            'visit_outside_day' => 'The visit exceeds the daily time limit.', 'budget_exceeded' => 'Admissions and transport estimates exceed the trip budget.',
            'unknown_cost' => 'A reviewed admission or usable transport price is unavailable.', 'unreachable_leg' => 'There is no supported road connection between these stops.',
            'unknown_leg' => 'Road routing evidence is unavailable.', 'origin_discontinuity' => 'The route does not connect with a neighboring day.'];

        return $label.($messages[$reason['code']] ?? ucfirst(str_replace('_', ' ', $reason['code'])).'.').' No proposal was saved.';
    }

    public function request(User $actor, Trip $trip, int $revision, string $key, ?int $head): GenerationRun
    {
        $run = $this->enqueue($actor, $trip, $revision, $key, $head);
        if ($run->isPending()) {
            // After the commit, so a worker started now can see the job.
            $this->worker->ensure();
        }

        return $run;
    }

    private function enqueue(User $actor, Trip $trip, int $revision, string $key, ?int $head): GenerationRun
    {
        Gate::forUser($actor)->authorize('update', $trip);
        $this->requireRevision($trip, $revision);
        // A replay should still find its original run if catalog readiness changes.
        $existing = GenerationRun::where('trip_id', $trip->id)->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }
        $snapshot = $this->inputs->capture($trip);
        abort_unless($snapshot['revision'] === $revision, 409, 'The trip changed. Reload it before generating.');
        $snapshot['removed_by_you'] = $this->removedByHand($trip, $snapshot);
        $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $trip, $revision, $key, $head, $snapshot, $hash) {
            $trip = $this->ownedDraft($actor, $trip);
            $this->requireRevision($trip, $revision);
            $runs = GenerationRun::where('trip_id', $trip->id);
            $existing = (clone $runs)->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $existing;
            }
            $latest = (clone $runs)->latest('id')->first();
            $pending = (clone $runs)->where('input_revision', $revision)->whereIn('status', GenerationRun::PENDING)->latest('id')->first();
            if ($pending !== null && $this->outdated($pending)) {
                // A run from an older planner can never succeed, so replace it instead of queueing it again.
                $this->finish($pending, GenerationRun::FAILED, $this->reason('engine_revision_changed'));
                $latest = $pending;
                $head = $pending->id;
                $pending = null;
            }
            if ($pending !== null) {
                if ($this->stalled($pending)) {
                    // The worker was away or lost the job. A second job is safe: only one can claim the run.
                    $pending->queued_at = now();
                    $this->push($pending);
                }

                return $pending;
            }
            if ($latest?->input_revision === $revision && ($latest->id !== $head
                    || ($latest->snapshot_hash === $hash && $latest->algorithm_version === ItineraryGenerator::REVISION && $latest->status === GenerationRun::COMPLETED))) {
                return $latest;
            }
            // Plans for settings the traveller has since changed are no longer wanted.
            $this->supersedePending($trip->id);
            $run = GenerationRun::create([
                'trip_id' => $trip->id, 'requested_by_user_id' => $actor->id, 'input_revision' => $revision,
                'idempotency_key' => $key, 'snapshot_hash' => $hash, 'input_snapshot' => $snapshot,
                'algorithm_version' => ItineraryGenerator::REVISION, 'status' => GenerationRun::QUEUED,
            ]);
            $this->push($run);

            return $run;
        }, 3);
    }

    /** @return list<string> visits removed by hand from the newest saved itinerary that no newer choice asks for again */
    private function removedByHand(Trip $trip, array $snapshot): array
    {
        $newest = DB::table('itinerary_versions')->where('trip_id', $trip->id)->orderByDesc('version_number')->first(['id', 'algorithm_summary_json']);
        $removed = $newest === null ? [] : (json_decode($newest->algorithm_summary_json ?? '{}', true)['removed_by_you'] ?? []);
        $before = $removed ? GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $newest->id)->first()?->input_snapshot : null;

        return ItineraryInput::stillRemoved($removed, $before ?? [], $snapshot);
    }

    private function supersedePending(int $tripId): void
    {
        GenerationRun::where('trip_id', $tripId)->whereIn('status', GenerationRun::PENDING)->lockForUpdate()->get()
            ->each(fn ($old) => $this->finish($old, GenerationRun::CANCELLED, $this->reason('superseded')));
    }

    /** What a waiting traveller should know. Null while the run is still within its usual time. */
    public function notice(GenerationRun $run): ?string
    {
        if (! $run->isPending()) {
            return null;
        }
        if ($this->outdated($run)) {
            return 'The planner was updated after this request was made. Try again to use the current version.';
        }
        if ($this->stalled($run)) {
            return 'The planner has not responded for a while. Your trip is saved. Try again now, or come back later.';
        }
        if ($run->status === GenerationRun::QUEUED && ($run->diagnostics['reasons'][0]['code'] ?? null) === 'provider_retry') {
            return 'The road service did not answer. The planner will try again in a moment.';
        }
        $since = $run->status === GenerationRun::PROCESSING ? ($run->started_at ?? $run->created_at) : ($run->queued_at ?? $run->created_at);
        if ($since === null || $since->diffInSeconds(now()) < (int) config('planner.queue.notice_after')) {
            return null;
        }
        if ($run->status === GenerationRun::PROCESSING) {
            return 'Still working on your plan. Long trips can take a few minutes. You can leave this page and come back.';
        }

        return $this->worker->alive()
            ? 'This is taking longer than usual to start because the planner is busy. Your request is saved. You can leave this page and come back.'
            : 'This is taking longer than usual to start: the planner is not running at the moment. Your request is saved and starts as soon as it is back.';
    }

    public function stalled(GenerationRun $run): bool
    {
        return $this->outdated($run) || $run->isPending() && ! $run->lease_until?->isFuture()
            && $run->updated_at !== null && $run->updated_at->diffInSeconds(now()) >= (int) config('planner.queue.requeue_after');
    }

    private function outdated(GenerationRun $run): bool
    {
        return $run->status === GenerationRun::QUEUED && $run->algorithm_version !== ItineraryGenerator::REVISION;
    }

    /**
     * Bring one waiting run back on track: replace a lost job, take over from a worker that stopped, or fail it with
     * a reason. Runs whose worker is still reporting are left alone, and the attempt limit always ends the cycle.
     */
    public function recover(GenerationRun $run): GenerationRun
    {
        if (! $run->isPending() || $this->outdated($run)) {
            return $run;
        }
        $run = DB::transaction(function () use ($run) {
            [$trip, $locked] = $this->lock($run->trip_id, $run->id);
            if ($locked === null || ! $locked->isPending() || $locked->lease_until?->isFuture()) {
                return $locked ?? $run;
            }
            if (! $this->current($trip, $locked)) {
                $this->finish($locked, GenerationRun::FAILED, $this->reason('revision_changed'));
            } elseif ($locked->status === GenerationRun::PROCESSING) {
                // The lease is renewed by every heartbeat, so an expired one means the worker stopped.
                if ($locked->attempts >= self::MAX_ATTEMPTS) {
                    $this->finish($locked, GenerationRun::FAILED, $this->reason('attempts_exhausted'));
                } else {
                    Log::warning('Itinerary worker stopped during a run. Queued again.', ['run_id' => $locked->id, 'trip_id' => $locked->trip_id, 'attempts' => $locked->attempts]);
                    $locked->forceFill(['status' => GenerationRun::QUEUED, 'attempt_token' => null, 'lease_until' => null, 'stage' => null, 'queued_at' => now()]);
                    $this->push($locked);
                }
            } else {
                $waited = ($locked->queued_at ?? $locked->created_at)->diffInSeconds(now());
                $busy = $this->worker->alive();
                if ($waited >= (int) config('planner.queue.queue_deadline') && ! $busy) {
                    $this->finish($locked, GenerationRun::FAILED, $this->reason('queue_timeout'));
                } elseif ($locked->updated_at->diffInSeconds(now()) >= (int) config('planner.queue.lost_job_after') && ! $this->hasJob($locked)) {
                    $this->push($locked);
                }
            }

            return $locked;
        }, 3);
        if ($run->status === GenerationRun::QUEUED && ! $run->lease_until?->isFuture()) {
            $this->worker->ensure();
        }

        return $run;
    }

    /** @return int how many waiting runs were checked */
    public function recoverAll(): int
    {
        $runs = GenerationRun::whereIn('status', GenerationRun::PENDING)->orderBy('id')->limit(200)->get();
        $runs->each(fn ($run) => $this->recover($run));

        return $runs->count();
    }

    public function cancel(User $actor, Trip $trip, int $runId): GenerationRun
    {
        return DB::transaction(function () use ($actor, $trip, $runId) {
            $this->ownedDraft($actor, $trip);
            $run = GenerationRun::where('trip_id', $trip->id)->whereKey($runId)->lockForUpdate()->firstOrFail();
            if ($run->isPending()) {
                // A worker already on it finds out at its next heartbeat and cannot save its result.
                $this->finish($run, GenerationRun::CANCELLED, $this->reason('cancelled'));
            }

            return $run;
        }, 3);
    }

    private function push(GenerationRun $run): void
    {
        $id = Queue::connection('itineraries')->push(new GenerateItinerary($run->trip_id, $run->id));
        $run->forceFill(['job_id' => $id === null ? null : (string) $id, 'queued_at' => $run->status === GenerationRun::QUEUED ? ($run->queued_at ?? now()) : $run->queued_at,
            'updated_at' => now()])->save();
    }

    private function hasJob(GenerationRun $run): bool
    {
        return $run->job_id !== null && DB::table(config('queue.connections.itineraries.table'))->where('id', $run->job_id)->exists();
    }

    public function claim(int $tripId, int $runId): ?GenerationRun
    {
        return DB::transaction(function () use ($tripId, $runId) {
            [$trip, $run] = $this->lock($tripId, $runId);
            if ($run === null || ! $run->isPending() || $run->lease_until?->isFuture()) {
                return null;
            }
            if (! $this->current($trip, $run)) {
                $this->finish($run, GenerationRun::FAILED, $this->reason('revision_changed'));

                return null;
            }
            if ($run->algorithm_version !== ItineraryGenerator::REVISION) {
                $this->finish($run, GenerationRun::FAILED, $this->reason('engine_revision_changed'));

                return null;
            }
            if ($run->attempts >= self::MAX_ATTEMPTS) {
                $this->finish($run, GenerationRun::FAILED, $this->reason('attempts_exhausted'));

                return null;
            }
            $run->forceFill([
                'status' => GenerationRun::PROCESSING, 'attempts' => $run->attempts + 1, 'attempt_token' => (string) Str::uuid(),
                'lease_until' => now()->addSeconds((int) config('planner.queue.lease')), 'started_at' => now(), 'heartbeat_at' => now(),
                'stage' => null, 'diagnostics' => null,
            ])->save();

            return $run;
        }, 3);
    }

    /**
     * Report real progress and renew the lease. Stops the attempt when it was cancelled, taken over or ran too long;
     * PHP on Windows cannot stop a job at its timeout, so the limit is checked here as well.
     */
    public function heartbeat(GenerationRun $claim, string $stage): void
    {
        if ($claim->started_at->diffInSeconds(now()) >= (int) config('planner.queue.timeout')) {
            throw new GenerationInterrupted('generation_timeout');
        }
        $owned = GenerationRun::whereKey($claim->id)->where('status', GenerationRun::PROCESSING)->where('attempt_token', $claim->attempt_token);
        if ((clone $owned)->doesntExist()) {
            throw new GenerationInterrupted('superseded');
        }
        $owned->update(['stage' => $stage, 'heartbeat_at' => now(), 'lease_until' => now()->addSeconds((int) config('planner.queue.lease'))]);
    }

    public function complete(GenerationRun $claim, array $result): void
    {
        DB::transaction(function () use ($claim, $result) {
            [$trip, $run] = $this->lock($claim->trip_id, $claim->id);
            if (! $this->ownsAttempt($run, $claim)) {
                return;
            }
            if (! $this->current($trip, $run)) {
                $this->finish($run, GenerationRun::FAILED, $this->reason('revision_changed'));

                return;
            }
            // A job that finishes late must not add a version on top of a newer result.
            if (GenerationRun::where('trip_id', $run->trip_id)->where('id', '>', $run->id)->where('status', GenerationRun::COMPLETED)->exists()) {
                $this->finish($run, GenerationRun::CANCELLED, $this->reason('superseded'));

                return;
            }
            $succeeded = $result['status'] === 'succeeded';
            $version = $succeeded ? $this->writer->persist($run, $result) : null;
            $this->finish($run, $succeeded ? GenerationRun::COMPLETED : GenerationRun::FAILED,
                $result['diagnostics'] + ($result['status'] === 'infeasible' ? ['outcome' => 'infeasible'] : []), $version);
        }, 3);
    }

    public function retryProvider(GenerationRun $claim, int $delay): bool
    {
        return DB::transaction(function () use ($claim, $delay) {
            [$trip, $run] = $this->lock($claim->trip_id, $claim->id);
            if (! $this->ownsAttempt($run, $claim)) {
                return false;
            }
            if (! $this->current($trip, $run) || $run->attempts >= self::MAX_ATTEMPTS) {
                $this->finish($run, GenerationRun::FAILED, $this->reason($this->current($trip, $run) ? 'provider_unavailable' : 'revision_changed'));

                return false;
            }
            $run->forceFill([
                'status' => GenerationRun::QUEUED, 'attempt_token' => null, 'lease_until' => now()->addSeconds($delay), 'stage' => null,
                'queued_at' => now(), 'diagnostics' => $this->reason('provider_retry'),
            ])->save();

            return true;
        }, 3);
    }

    public function queueExhausted(int $tripId, int $runId): void
    {
        DB::transaction(function () use ($tripId, $runId) {
            [$trip, $run] = $this->lock($tripId, $runId);
            if ($run !== null && $run->isPending() && ! $run->lease_until?->isFuture()) {
                $this->finish($run, GenerationRun::FAILED, $this->reason($this->current($trip, $run) ? 'attempts_exhausted' : 'revision_changed'));
            }
        }, 3);
    }

    public function activate(User $actor, Trip $trip, int $versionId, int $revision, ?int $expectedActive): void
    {
        DB::transaction(function () use ($actor, $trip, $versionId, $revision, $expectedActive) {
            $trip = $this->ownedDraft($actor, $trip);
            $this->requireRevision($trip, $revision);
            $runs = GenerationRun::where('trip_id', $trip->id)->where('result_version_id', $versionId);
            $run = $runs->lockForUpdate()->firstOrFail();
            abort_unless($run->status === GenerationRun::COMPLETED && $run->input_revision === $trip->input_revision,
                409, 'This proposal belongs to an earlier trip revision. Generate a new one.');
            $versions = DB::table('itinerary_versions')->where('trip_id', $trip->id);
            $proposal = (clone $versions)->where('id', $versionId)->lockForUpdate()->first();
            abort_if($proposal === null, 404);
            if ($proposal->status === 'active') {
                return;
            }
            $active = (clone $versions)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($proposal->status === 'draft' && ($active === null ? null : (int) $active->id) === $expectedActive,
                409, 'The active itinerary changed. Reload the proposal before activating.');
            if ($active !== null) {
                (clone $versions)->where('id', $active->id)->update(['status' => 'superseded']);
                app(VisitProgress::class)->carryOver((int) $active->id, $versionId);
            }
            (clone $versions)->where('id', $versionId)->update(['status' => 'active']);
        }, 3);
    }

    private function ownedDraft(User $actor, Trip $trip): Trip
    {
        $locked = Trip::withTrashed()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
        Gate::forUser($actor->fresh())->authorize('update', $locked);

        return $locked;
    }

    private function requireRevision(Trip $trip, int $revision): void
    {
        abort_unless($trip->input_revision === $revision, 409, 'The trip changed. Reload it and try again.');
    }

    private function lock(int $tripId, int $runId): array
    {
        $trip = Trip::withTrashed()->whereKey($tripId)->lockForUpdate()->first();
        $run = $trip === null ? null : GenerationRun::where('trip_id', $tripId)->whereKey($runId)->lockForUpdate()->first();

        return [$trip, $run];
    }

    private function current(?Trip $trip, GenerationRun $run): bool
    {
        return $trip !== null && in_array($trip->state(), TripLifecycle::EDITABLE, true)
            && (int) $trip->user_id === (int) $run->requested_by_user_id && $trip->input_revision === $run->input_revision;
    }

    private function ownsAttempt(?GenerationRun $run, GenerationRun $claim): bool
    {
        return $run !== null && $run->status === GenerationRun::PROCESSING && $run->attempt_token === $claim->attempt_token;
    }

    private function finish(GenerationRun $run, string $status, array $diagnostics, ?int $version = null): void
    {
        $run->forceFill([
            'status' => $status, 'diagnostics' => $diagnostics, 'result_version_id' => $version,
            'attempt_token' => null, 'lease_until' => null, 'finished_at' => now(), 'stage' => null,
            'failed_at' => $status === GenerationRun::FAILED ? now() : null,
            'failure_reason' => in_array($status, [GenerationRun::FAILED, GenerationRun::CANCELLED], true) ? ($diagnostics['reasons'][0]['code'] ?? 'unknown') : null,
        ])->save();
        if ($status === GenerationRun::FAILED) {
            $infeasible = ($diagnostics['outcome'] ?? null) === 'infeasible';
            Log::log($infeasible ? 'warning' : 'error', 'Itinerary generation '.($infeasible ? 'infeasible' : 'failed').'.', [
                'run_id' => $run->id, 'trip_id' => $run->trip_id, 'attempts' => $run->attempts,
                'reasons' => array_slice($diagnostics['reasons'] ?? [], 0, 5),
            ]);
        }
    }

    private function reason(string $code): array
    {
        return ['reasons' => [['code' => $code]]];
    }
}
