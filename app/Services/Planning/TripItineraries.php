<?php

namespace App\Services\Planning;

use App\Models\GenerationRun;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a trip has by way of itineraries, read from the saved versions and runs. Nothing is stored here:
 * "outdated" means the version was built for another input revision than the trip has now.
 */
final class TripItineraries
{
    public const NOT_GENERATED = 'not_generated';

    public const GENERATING = 'generating';

    /** A proposal for the current settings is waiting to be activated. */
    public const PROPOSED = 'proposed';

    /** The activated itinerary matches the current settings. */
    public const SELECTED = 'selected';

    /** Everything saved was built for earlier settings. */
    public const OUTDATED = 'outdated';

    public const FAILED = 'failed';

    /**
     * @return array{sync: bool, state: string, versions: Collection, active: ?object, proposal: ?object, run: ?GenerationRun}
     *                                                                                                                         versions are newest first, each with `outdated` and `label`; run is the latest request.
     */
    public function for(Trip $trip): array
    {
        $versions = DB::table('itinerary_versions as version')
            ->leftJoin('generation_runs as run', 'run.result_version_id', '=', 'version.id')
            ->where('version.trip_id', $trip->id)->orderByDesc('version.version_number')
            ->get(['version.id', 'version.version_number', 'version.status', 'version.created_at', 'run.input_revision']);
        foreach ($versions as $version) {
            $version->outdated = $version->input_revision !== null && (int) $version->input_revision !== $trip->input_revision;
        }
        $active = $versions->firstWhere('status', 'active');
        // A draft older than the itinerary the traveller activated was passed over, so it is not waiting for them.
        $proposal = $versions->first(fn ($version) => $version->status === 'draft' && ! $version->outdated
            && $version->input_revision !== null
            && ($active === null || $active->outdated || $version->version_number > $active->version_number));
        foreach ($versions as $version) {
            $version->label = match (true) {
                $version->status === 'active' => 'Active',
                $version->status === 'superseded' => 'Previously active',
                $version->outdated => 'Not activated',
                $active !== null && ! $active->outdated && $version->version_number < $active->version_number => 'Earlier proposal',
                default => 'Proposal',
            }.($version->outdated ? ' · Outdated' : '');
        }
        $run = GenerationRun::where('trip_id', $trip->id)->latest('id')->first();
        $current = $run?->input_revision === $trip->input_revision;

        // Only Saved choices changed: opening the active itinerary adds them, so nothing needs generating.
        $sync = $active !== null && $active->outdated && $proposal === null && app(ItinerarySync::class)->pending($trip) !== null;

        return [
            'sync' => $sync,
            'state' => match (true) {
                $current && $run->isPending() => self::GENERATING,
                $active !== null && ! $active->outdated => self::SELECTED,
                $proposal !== null => self::PROPOSED,
                $current && $run->status === GenerationRun::FAILED => self::FAILED,
                $versions->isNotEmpty() => self::OUTDATED,
                default => self::NOT_GENERATED,
            },
            'versions' => $versions,
            'active' => $active,
            'proposal' => $proposal,
            'run' => $run,
        ];
    }
}
