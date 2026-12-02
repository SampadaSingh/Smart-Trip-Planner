<?php

namespace App\Services\Planning;

use App\Jobs\GenerateItinerary;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class ItineraryGenerationRuns
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private ItineraryInput $inputs, private ItineraryProposalWriter $writer) {}

    public function request(User $actor, Trip $trip, int $revision, string $key, ?int $head): GenerationRun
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
            $pending = (clone $runs)->where('input_revision', $revision)->whereIn('status', ['queued', 'running'])->latest('id')->first();
            if ($pending !== null) {
                return $pending;
            }
            if ($latest?->input_revision === $revision && ($latest->id !== $head
                    || ($latest->snapshot_hash === $hash && $latest->algorithm_version === ItineraryGenerator::REVISION && $latest->status !== 'failed'))) {
                return $latest;
            }
            $run = GenerationRun::create([
                'trip_id' => $trip->id, 'requested_by_user_id' => $actor->id, 'input_revision' => $revision,
                'idempotency_key' => $key, 'snapshot_hash' => $hash, 'input_snapshot' => $snapshot,
                'algorithm_version' => ItineraryGenerator::REVISION, 'status' => 'queued',
            ]);
            Queue::connection('itineraries')->push(new GenerateItinerary($trip->id, $run->id));

            return $run;
        }, 3);
    }

    public function claim(int $tripId, int $runId): ?GenerationRun
    {
        return DB::transaction(function () use ($tripId, $runId) {
            [$trip, $run] = $this->lock($tripId, $runId);
            if ($run === null || ! in_array($run->status, ['queued', 'running'], true) || $run->lease_until?->isFuture()) {
                return null;
            }
            if (! $this->current($trip, $run)) {
                $this->finish($run, 'failed', $this->reason('revision_changed'));

                return null;
            }
            if ($run->algorithm_version !== ItineraryGenerator::REVISION) {
                $this->finish($run, 'failed', $this->reason('engine_revision_changed'));

                return null;
            }
            if ($run->attempts >= self::MAX_ATTEMPTS) {
                $this->finish($run, 'failed', $this->reason('attempts_exhausted'));

                return null;
            }
            $run->forceFill([
                'status' => 'running', 'attempts' => $run->attempts + 1, 'attempt_token' => (string) Str::uuid(),
                'lease_until' => now()->addSeconds(100), 'started_at' => $run->started_at ?? now(),
            ])->save();

            return $run;
        }, 3);
    }

    public function complete(GenerationRun $claim, array $result): void
    {
        DB::transaction(function () use ($claim, $result) {
            [$trip, $run] = $this->lock($claim->trip_id, $claim->id);
            if (! $this->ownsAttempt($run, $claim)) {
                return;
            }
            if (! $this->current($trip, $run)) {
                $this->finish($run, 'failed', $this->reason('revision_changed'));

                return;
            }
            $version = $result['status'] === 'succeeded' ? $this->writer->persist($run, $result) : null;
            $this->finish($run, $result['status'], $result['diagnostics'], $version);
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
                $this->finish($run, 'failed', $this->reason($this->current($trip, $run) ? 'provider_unavailable' : 'revision_changed'));

                return false;
            }
            $run->forceFill([
                'status' => 'queued', 'attempt_token' => null, 'lease_until' => now()->addSeconds($delay),
                'diagnostics' => $this->reason('provider_retry'),
            ])->save();

            return true;
        }, 3);
    }

    public function queueExhausted(int $tripId, int $runId): void
    {
        DB::transaction(function () use ($tripId, $runId) {
            [$trip, $run] = $this->lock($tripId, $runId);
            if ($run !== null && in_array($run->status, ['queued', 'running'], true) && ! $run->lease_until?->isFuture()) {
                $this->finish($run, 'failed', $this->reason($this->current($trip, $run) ? 'attempts_exhausted' : 'revision_changed'));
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
            abort_unless($run->status === 'succeeded' && $run->input_revision === $trip->input_revision,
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
        return $trip !== null && ! $trip->trashed() && $trip->status === 'draft'
            && (int) $trip->user_id === (int) $run->requested_by_user_id && $trip->input_revision === $run->input_revision;
    }

    private function ownsAttempt(?GenerationRun $run, GenerationRun $claim): bool
    {
        return $run !== null && $run->status === 'running' && $run->attempt_token === $claim->attempt_token;
    }

    private function finish(GenerationRun $run, string $status, array $diagnostics, ?int $version = null): void
    {
        $run->forceFill([
            'status' => $status, 'diagnostics' => $diagnostics, 'result_version_id' => $version,
            'attempt_token' => null, 'lease_until' => null, 'finished_at' => now(),
        ])->save();
    }

    private function reason(string $code): array
    {
        return ['reasons' => [['code' => $code]]];
    }
}
