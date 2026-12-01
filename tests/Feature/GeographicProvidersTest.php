<?php

namespace Tests\Feature;

use App\Services\Geographic\DistanceMatrixService;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OverpassService;
use App\Services\Geographic\RoutingService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GeographicProvidersTest extends TestCase
{
    public function test_forward_geocoding_normalizes_bounds_and_caches_identified_requests(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::response([$this->place()])]);
        $service = app(GeocodingService::class);
        $first = $service->search('Kathmandu');
        $this->assertSame($first, $service->search('Kathmandu'));
        $this->assertSame([27.6, 85.2, 27.8, 85.4], $first[0]['bbox']);
        $this->assertSame(27.7, $first[0]['latitude']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['countrycodes'] === 'np' && $request['format'] === 'jsonv2'
            && str_contains($request->header('User-Agent')[0], 'SmartItineraryPlanner/1.0'));
    }

    public function test_reverse_geocoding_and_public_service_budget_are_shared_between_service_instances(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->place())]);
        $this->assertSame('Kathmandu, Nepal', app(GeocodingService::class)->reverse(27.7, 85.3)['name']);
        try {
            app(GeocodingService::class)->search('Pokhara');
            $this->fail('A second uncached request bypassed the shared budget.');
        } catch (GeographicException $exception) {
            $this->assertSame(429, $exception->status);
            $this->assertSame(1, $exception->retryAfter);
        }
        Http::assertSentCount(1);
        $this->travel(1)->seconds();
        $this->assertSame(85.3, app(GeocodingService::class)->reverse(27.71, 85.3)['longitude']);
        Http::assertSentCount(2);
    }

    public function test_real_empty_search_is_cacheable_and_not_confused_with_provider_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::response([])]);
        $this->assertSame([], app(GeocodingService::class)->search('Unknown village'));
        $this->assertSame([], app(GeocodingService::class)->search('Unknown village'));
        Http::assertSentCount(1);
    }

    public function test_transient_provider_failure_retries_through_the_same_one_second_budget(): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::sequence()->pushStatus(503)->push([$this->place()])]);
        $this->assertCount(1, app(GeocodingService::class)->search('Kathmandu'));
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_retry_after_is_respected_globally_and_is_not_cached_as_empty_data(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::sequence()->pushStatus(429, ['Retry-After' => '15'])->push([$this->place()])]);
        foreach (['Kathmandu', 'Kathmandu'] as $query) {
            try {
                app(GeocodingService::class)->search($query);
                $this->fail('Provider rate limiting must be visible.');
            } catch (GeographicException $exception) {
                $this->assertSame(429, $exception->status);
                $this->assertSame(15, $exception->retryAfter);
            }
        }
        Http::assertSentCount(1);
        $this->travel(16)->seconds();
        $this->assertCount(1, app(GeocodingService::class)->search('Kathmandu'));
        Http::assertSentCount(2);
    }

    #[DataProvider('invalidGeocoderResponses')]
    public function test_invalid_provider_results_are_not_cached(mixed $payload, int $status = 200): void
    {
        $this->freezeTime();
        config(['geographic.retries' => 0, 'geographic.max_response_bytes' => 2000]);
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::sequence()->push($payload, $status)->push([$this->place()])]);
        try {
            app(GeocodingService::class)->search('Kathmandu');
            $this->fail('Invalid geographic data was accepted.');
        } catch (GeographicException $exception) {
            $this->assertGreaterThanOrEqual(400, $exception->status);
        }
        $this->travel(2)->seconds();
        $this->assertCount(1, app(GeocodingService::class)->search('Kathmandu'));
        Http::assertSentCount(2);
    }

    public static function invalidGeocoderResponses(): array
    {
        return [
            'invalid json' => ['not json'], 'error object' => [['error' => 'bad request']], 'empty object' => ['{}'],
            'bad coordinate' => [[['display_name' => 'Bad', 'lat' => 91, 'lon' => 20, 'osm_type' => 'node', 'osm_id' => 1]]],
            'oversize' => [str_repeat('x', 2001)], 'redirect' => [[], 302], 'downtime' => [[], 503],
        ];
    }

    public function test_connection_failure_is_sanitized(): void
    {
        config(['geographic.retries' => 0]);
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::failedConnection('private upstream detail')]);
        try {
            app(GeocodingService::class)->search('Kathmandu');
            $this->fail('A failed provider request was accepted.');
        } catch (GeographicException $exception) {
            $this->assertSame(503, $exception->status);
            $this->assertStringNotContainsString('private upstream detail', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_identical_request_lock_prevents_duplicate_provider_work(): void
    {
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => function () {
            try {
                app(GeocodingService::class)->search('Kathmandu');
                $this->fail('Nested duplicate request was not locked.');
            } catch (GeographicException $exception) {
                $this->assertSame(429, $exception->status);
            }

            return Http::response([$this->place()]);
        }]);
        $this->assertCount(1, app(GeocodingService::class)->search('Kathmandu'));
        Http::assertSentCount(1);
    }

    public function test_overpass_builds_bounded_allowlisted_node_way_relation_query(): void
    {
        Http::preventStrayRequests();
        Http::fake(['overpass-api.de/api/interpreter' => Http::response(['elements' => [['type' => 'node', 'id' => 12]]])]);
        $this->assertCount(1, app(OverpassService::class)->fetch(['lat' => 27.7, 'lng' => 85.3, 'radius' => 500], ['museums']));
        Http::assertSent(fn (Request $request) => str_contains($request['data'], 'nwr["tourism"="museum"](around:500,27.7,85.3)')
            && str_contains($request['data'], 'out center meta 5001;'));
    }

    public function test_overpass_area_is_intersected_with_a_bounded_box(): void
    {
        Http::preventStrayRequests();
        Http::fake(['overpass-api.de/api/interpreter' => Http::response(['elements' => []])]);
        $this->assertSame([], app(OverpassService::class)->fetch(['area' => 3600123, 'bbox' => [27.6, 85.2, 27.8, 85.4]], ['atms']));
        Http::assertSent(fn (Request $request) => str_contains($request['data'], 'area(3600123)->.searchArea;')
            && str_contains($request['data'], '(area.searchArea)(27.6,85.2,27.8,85.4)'));
    }

    #[DataProvider('invalidScopes')]
    public function test_overpass_rejects_unbounded_or_invalid_scopes_before_http(array $scope, array $categories = []): void
    {
        Http::preventStrayRequests();
        try {
            app(OverpassService::class)->fetch($scope, $categories);
            $this->fail('An invalid geographic scope was accepted.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public static function invalidScopes(): array
    {
        return [[[]], [['area' => 3600123]], [['bbox' => [-20, 20, 40, 50]]], [['lat' => 91, 'lng' => 80, 'radius' => 500]],
            [['lat' => 27, 'lng' => 85, 'radius' => 25001]], [['lat' => 27, 'lng' => 85, 'radius' => 500], ['injected-selector']]];
    }

    #[DataProvider('partialOverpassResponses')]
    public function test_partial_overpass_data_is_not_a_successful_import(array $response): void
    {
        Http::preventStrayRequests();
        Http::fake(['overpass-api.de/api/interpreter' => Http::response($response)]);
        config(['geographic.max_overpass_elements' => 1]);
        $this->expectException(GeographicException::class);
        app(OverpassService::class)->fetch(['lat' => 27, 'lng' => 85, 'radius' => 500]);
    }

    public static function partialOverpassResponses(): array
    {
        return [[['remark' => 'runtime timeout', 'elements' => []]], [['elements' => [[], []]]], [['elements' => 'invalid']]];
    }

    public function test_road_route_uses_osrm_coordinate_order_units_and_reuses_geometry_without_caller_ids(): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/route/*' => Http::response($this->routeResponse())]);
        $coordinates = $this->coordinates();
        $coordinates[0]['id'] = 'first-user-id';
        $first = app(RoutingService::class)->route($coordinates);
        $coordinates[0]['id'] = 'second-user-id';
        $second = app(RoutingService::class)->route($coordinates);
        $this->assertSame('first-user-id', $first['coordinates'][0]['id']);
        $this->assertSame('second-user-id', $second['coordinates'][0]['id']);
        $this->assertSame(1200.0, $second['distance_meters']);
        $this->assertSame(180.0, $second['duration_seconds']);
        $this->assertSame('road', $second['distance_type']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '85.3000000,27.7000000;85.3100000,27.7100000')
            && $request['geometries'] === 'geojson');
    }

    public function test_matrix_preserves_directed_values_null_cells_and_current_caller_order(): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/table/*' => Http::response([
            'code' => 'Ok', 'distances' => [[0, 1200], [null, 0]], 'durations' => [[0, 180], [null, 0]],
        ])]);
        $coordinates = $this->coordinates();
        $coordinates[0]['id'] = 1;
        $first = app(DistanceMatrixService::class)->matrix($coordinates);
        $coordinates[0]['id'] = 9;
        $second = app(DistanceMatrixService::class)->matrix($coordinates);
        $this->assertSame([[0, 1200], [null, 0]], $first['distances']);
        $this->assertSame([[0, 180], [null, 0]], $first['durations']);
        $this->assertSame(9, $second['coordinates'][0]['id']);
        $this->assertSame('meters', $first['distance_unit']);
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidRoutingResults')]
    public function test_unreachable_or_malformed_routes_never_become_road_results(array $response): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/route/*' => Http::response($response)]);
        $this->expectException(GeographicException::class);
        app(RoutingService::class)->route($this->coordinates());
    }

    public static function invalidRoutingResults(): array
    {
        return [[['code' => 'NoRoute']], [['code' => 'NoSegment']], [['code' => 'Ok', 'routes' => [['distance' => -1, 'duration' => 0]]]],
            [['code' => 'Ok', 'routes' => [['distance' => 100, 'duration' => 10, 'geometry' => ['type' => 'LineString', 'coordinates' => [[85, 91], [85, 27]]]]]]]];
    }

    #[DataProvider('invalidMatrices')]
    public function test_partial_or_inconsistent_matrices_are_rejected(array $response): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/table/*' => Http::response($response)]);
        $this->expectException(GeographicException::class);
        app(DistanceMatrixService::class)->matrix($this->coordinates());
    }

    public static function invalidMatrices(): array
    {
        return [[['code' => 'NoTable']], [['code' => 'NotImplemented']], [['code' => 'Ok', 'distances' => [[0, 1]], 'durations' => [[0, 1]]]],
            [['code' => 'Ok', 'distances' => [[0, 1], [1, 0]], 'durations' => [[0, 1], [1, 0]], 'fallback_speed_cells' => [[0, 1]]]],
            [['code' => 'Ok', 'distances' => [[0, null], [1, 0]], 'durations' => [[0, 1], [1, 0]]]]];
    }

    public function test_unsupported_transport_profile_is_rejected_without_network(): void
    {
        Http::preventStrayRequests();
        try {
            app(RoutingService::class)->route($this->coordinates(), 'walking');
            $this->fail('The driving provider was exposed as walking.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public function test_osrm_http_400_no_segment_is_an_explicit_unreachable_result(): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/route/*' => Http::response(['code' => 'NoSegment'], 400)]);
        try {
            app(RoutingService::class)->route($this->coordinates());
            $this->fail('An unsnappable location was accepted.');
        } catch (GeographicException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertStringContainsString('No road route', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    private function place(): array
    {
        return ['display_name' => 'Kathmandu, Nepal', 'lat' => '27.7', 'lon' => '85.3', 'boundingbox' => ['27.6', '27.8', '85.2', '85.4'],
            'osm_type' => 'relation', 'osm_id' => 1234, 'address' => ['city' => 'Kathmandu', 'country_code' => 'np']];
    }

    private function coordinates(): array
    {
        return [['latitude' => 27.7, 'longitude' => 85.3], ['latitude' => 27.71, 'longitude' => 85.31]];
    }

    private function routeResponse(): array
    {
        return ['code' => 'Ok', 'routes' => [['distance' => 1200, 'duration' => 180,
            'geometry' => ['type' => 'LineString', 'coordinates' => [[85.3, 27.7], [85.31, 27.71]]],
            'legs' => [['distance' => 1200, 'duration' => 180]]]],
            'waypoints' => [['location' => [85.3, 27.7]], ['location' => [85.31, 27.71]]]];
    }
}
