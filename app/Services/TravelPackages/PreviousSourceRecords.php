<?php

namespace App\Services\TravelPackages;

use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Replaces the older trekking_routes rows that were imported from the same site.
 *
 * Only web_reference rows on the configured host are considered. A row is deleted when its page now has
 * a travel package and nothing depends on it; a row that a trip or itinerary uses, or that an
 * administrator verified, edited or published, is kept and marked "superseded". Affected rows and their
 * stages are written to a JSON backup before anything changes.
 */
final class PreviousSourceRecords
{
    /** @param list<string>|null $replacedUrls Dry run: URLs that would exist as packages; null = read them from the database. */
    public function replace(bool $dryRun, ?array $replacedUrls, string $stamp): array
    {
        $rows = $this->inspect($replacedUrls);
        $result = ['found' => count($rows), 'stages_found' => array_sum(array_column($rows, 'stages')), 'deleted' => 0, 'stages_deleted' => 0,
            'superseded' => 0, 'kept' => 0, 'backup' => null, 'dry_run' => $dryRun, 'rows' => $rows];
        foreach ($rows as $row) {
            $result[$row['action']]++;
            $result['stages_deleted'] += $row['action'] === 'deleted' ? $row['stages'] : 0;
        }
        if ($dryRun || $result['deleted'] + $result['superseded'] === 0) {
            return $result;
        }

        $result['backup'] = $this->backup(array_column($rows, 'id'), $stamp);
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $route = TrekkingRoute::whereKey($row['id'])->where('source_type', 'web_reference')->lockForUpdate()->first();
                if ($route === null || $row['action'] === 'kept') {
                    continue;
                }
                // Checked again under the lock: a traveller may have used the row since the inspection.
                if ($row['action'] === 'deleted' && $this->userLinks($route->id) === 0) {
                    $route->stages()->delete();
                    $route->delete();
                } else {
                    $route->forceFill(['import_status' => 'superseded'])->save();
                }
            }
        });

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function inspect(?array $replacedUrls = null): array
    {
        $host = (string) parse_url((string) config('travel_packages.source.base_url'), PHP_URL_HOST);
        $rows = [];
        foreach (TrekkingRoute::where('source_type', 'web_reference')->where('source_url', 'like', '%'.$host.'%')->withCount('stages')->orderBy('id')->get() as $route) {
            if (strtolower((string) parse_url($route->source_url, PHP_URL_HOST)) !== $host) {
                continue;
            }
            $links = $this->userLinks($route->id);
            $replaced = $replacedUrls === null
                ? TravelPackage::where('source_url_hash', hash('sha256', $route->source_url))->exists()
                : in_array($route->source_url, $replacedUrls, true);
            $rows[] = ['id' => $route->id, 'slug' => $route->slug, 'source_url' => $route->source_url, 'stages' => $route->stages_count, 'user_links' => $links]
                + match (true) {
                    ! $replaced => ['action' => 'kept', 'reason' => 'Its page was not imported as a travel package.'],
                    $links > 0 => ['action' => 'superseded', 'reason' => 'Used by a trip or itinerary.'],
                    $route->is_active || $route->isVerified() || filled($route->verified_fields) => ['action' => 'superseded', 'reason' => 'Reviewed, edited or published by an administrator.'],
                    default => ['action' => 'deleted', 'reason' => 'Unreviewed, unpublished and unused.'],
                };
        }

        return $rows;
    }

    /** Trips (including deleted ones that can be restored) and itinerary stops that point at the row. */
    private function userLinks(int $routeId): int
    {
        return DB::table('trips')->where('trekking_route_id', $routeId)->count()
            + DB::table('itinerary_stops')->join('trekking_stages', 'trekking_stages.id', '=', 'itinerary_stops.trekking_stage_id')
                ->where('trekking_stages.trekking_route_id', $routeId)->count();
    }

    private function backup(array $ids, string $stamp): string
    {
        $path = trim((string) config('travel_packages.report_directory'), '/')."/backup-trekking-routes-{$stamp}.json";
        $written = Storage::disk('local')->put($path, json_encode([
            'trekking_routes' => DB::table('trekking_routes')->whereIn('id', $ids)->orderBy('id')->get(),
            'trekking_stages' => DB::table('trekking_stages')->whereIn('trekking_route_id', $ids)->orderBy('id')->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (! $written) {
            throw new RuntimeException('The backup could not be written, so no previous record was changed.');
        }

        return $path;
    }
}
