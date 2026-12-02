# Geographic services

The [GeoJSONSeq ingestion module](OSM_GEOJSON_IMPORT.md) accepts local file arguments to `osm:import`, with separately searchable source places at `/api/osm/places`. Reviewed attraction APIs and the existing PBF/Overpass imports retain their current behavior. It does not import roads into the places catalog or prepare an OSRM graph.

Updated 2026-12-01 (Asia/Kathmandu). This is the approved **Phase 4 — Geographic Services** request. Older roadmap numbering called the Tailwind conversion Phase 4 and geography Phase 6; those historical records are preserved. This request includes geographic catalog support and minimal saved places, but does not authorize the later itinerary/optimization engine.

Implementation contracts below describe the current source. See [the completion report](PHASE_4_GEOGRAPHIC_REPORT.md) for actual test, database, import and browser evidence. A passing mocked test is not proof of live provider availability.

## Architecture and coordinate conventions

Blade pages and vanilla JavaScript call same-origin Laravel web routes returning JSON. Form Requests, active-role middleware, policies and CSRF protect provider and administrative operations. Local MySQL attractions remain the primary discovery source even if tiles or external services fail.

| Component | Responsibility |
|---|---|
| OpenStreetMap | Geographic source with retained element identity/tags and attribution |
| Leaflet 1.9.4 + markercluster 1.5.3 | Reusable client map, markers, clusters, selection and road polylines |
| `ProviderClient` | Configured endpoints, shared cache/miss locks, provider pacing, bounded HTTP and sanitized errors |
| `OverpassService` | Server-generated bounded `nwr` POI queries |
| `OsmTagNormalizer` | Node/way/relation normalization, deterministic categories and external snapshots |
| `OpenStreetMapImportService` | Scope preparation, preview, chunked idempotent persistence, curation preservation and run history |
| `GeocodingService` | Explicit submitted Nominatim forward/reverse lookups |
| `NearbyPlacesService`, `Haversine` | Bounding prefilter and great-circle proximity |
| `RoutingService`, `DistanceMatrixService` | OSRM road geometry and directed road distance/time matrices |
| `GeographicCatalogService` | Active local catalog queries, bounded markers, serialization and revision invalidation |

Application point objects are `{latitude, longitude}`. Leaflet uses `[latitude, longitude]`; OSRM URL tuples and GeoJSON coordinates use `[longitude, latitude]`. Bounding boxes use `[south, west, north, east]`. Nominatim's `[south,north,west,east]` response is explicitly reordered. Distances are meters, durations seconds. Nearby distance is `great_circle`; routing distance is `road`. Never present one as the other.

An `osm_node` coordinate represents the mapped OSM point, not a verified entrance. An `osm_center` coordinate represents a way/relation's approximate center, which need not lie inside the object or provide access. Route snapping does not certify a safe entrance.

## Configuration and deployment

`config/geographic.php` owns provider URLs, identification, timeouts, retries, cache TTLs, workload ceilings, category matching, actual OSRM profiles and tile configuration. `.env.example` provides:

```dotenv
GEOGRAPHIC_USER_AGENT=SmartItineraryPlanner/1.0
GEOGRAPHIC_CONTACT=
OVERPASS_URL=https://overpass-api.de/api/interpreter
NOMINATIM_URL=https://nominatim.openstreetmap.org
OSRM_URL=https://router.project-osrm.org
MAP_TILE_PROVIDER=maptiler
MAPTILER_API_KEY=
MAP_TILE_URL=https://tile.openstreetmap.org/{z}/{x}/{y}.png
```

Maps use the MapTiler SDK vector layer with `Language.ENGLISH`, independently of the browser language. A small Leaflet layer synchronizes the basemap through the SDK's public camera and resize APIs. Add your own MapTiler browser API key as `MAPTILER_API_KEY` in `.env`, then run `php artisan config:clear` and rebuild assets with `npm run build`. English names depend on the provider's translation coverage. The key is sent to the browser for tile requests; restrict it to your application's allowed origins in MapTiler Cloud. See [the MapTiler language example](https://docs.maptiler.com/leaflet/examples/map-language/).

Without a key, or if the vector layer cannot initialize (for example, WebGL is unavailable), the existing `MAP_TILE_URL` raster map remains usable with an explicit standard-map notice. Those fallback labels retain the raster provider's language. Set `MAP_TILE_PROVIDER=raster` to deliberately use the raster provider. The SDK and its CSS load only when a MapTiler key is configured. Existing markers, clusters, routes and stored place names are unchanged. The MapTiler SDK is pinned to version 5; the older Leaflet plugin is not used because it relies on renderer internals that changed in the current version.

Outbound identification combines the configured application user agent, actual `APP_URL` and optional contact. Configure an accurate production URL/contact; do not invent an identity. Endpoints are deployment configuration, never request-supplied URLs. Use approved hosted or self-hosted providers as demand grows. Configure `geographic.osrm.profiles` only for profiles the deployed dataset really supports; its default is `driving`. A driving server cannot be exposed as walking, cycling or transit by changing a UI label.

Current ceilings: response timeout 20 s, connection timeout 5 s, one retry (bounded exponential delay), 8 MiB raw HTTP body, 25 km radius, one square degree import bounding box, 5,000 OSM elements, 10 route points, 20 matrix points/400 cells, 20,000 geometry points, 250 markers, 25 list rows and 2,000 nearby prefilter candidates. These are application guardrails, not provider capacity entitlements. Nearby returns `truncated=true` when its candidate/output ceiling is reached; narrow the scope before relying on complete nearest-place coverage.

Use a shared database/Redis lock-capable cache across all web/CLI/queue instances. Process-local array cache is for tests only. Public Nominatim is paced to at most one request per second application-wide, including retries, with a shared host lock and next-request time. Other provider hosts also use configurable intervals. Busy requests return an actionable 429 and Retry-After rather than waiting indefinitely. Upstream Retry-After creates a shared cooldown. Identical cache misses use an atomic lock.

Do not configure a cache prefix/store independently for web and workers. An uncached rate-limit key on a separate host defeats shared pacing. Production should supervise queue workers and keep their reservation longer than the 75-second import timeout. The existing database queue retry-after defaults to 90 seconds. Use HTTPS for browser geolocation.

## Provider HTTP and caches

Requests use explicit connect/response timeouts, no redirects, an identifying user agent, JSON validation and response byte budgets checked by response headers/download progress and final body length. Compression is disabled so downloaded byte budgets also bound JSON body size. Transient connection/5xx failures may retry with exponential delay through the same provider limiter. Upstream failures, malformed data, unsupported results and partial Overpass responses are not cached as successful empty answers. Genuine empty local/provider search results are valid data.

Provider response keys include endpoint, method and ordered parameters; routing includes actual profile and ordered coordinates. Caller-specific point IDs are attached after cache retrieval, preventing one caller's identifiers leaking through shared route/matrix responses. Defaults: geocoding 24 hours; Overpass, routes and matrices one hour. Configuration can change TTLs. Cached retrieval timestamps stay the original retrieval time.

Local map-bounds responses cache for 60 seconds using `geographic.catalog_revision`; imports/admin catalog writes advance that revision. Public caches never contain per-user saved-state. Local list/nearby queries do not call Overpass.

## Ingestion and synchronization

Existing `destinations`, `attractions`, `attraction_categories`, `saved_places` and their constraints are reused. OSM identity is the existing unique `(osm_type,osm_id)`, distinct across node/way/relation. Same names or nearby differing IDs are review candidates, not an automatic merge rule. Required destination assignment is resolved before persistence.

Scopes are one city, center/radius, bounding box or administrative area. City selects a unique local destination first. Otherwise one explicit cached Nominatim search must resolve uniquely before creating a minimally sourced, unverified destination. Ambiguous cities require explicit destination selection. Coordinate/bbox/area imports require `--destination`. Existing imported records retain their destination unless an administrator explicitly reassigns it.

Administrative area queries must intersect a bounded box or center/radius; selected destination coordinates provide the default 5 km region if no explicit region is supplied. A country-scale area ID alone cannot authorize an unrestricted import. Overpass filters are generated from an allowlist; raw QL is never accepted. Queries request at most the element ceiling plus one. Over-limit, timeout/resource-limit remarks and malformed responses are rejected; the first N results are never labeled a complete import.

Supported category slugs: `attractions`, `historic`, `museums`, `religious`, `parks`, `viewpoints`, `nature`, `restaurants`, `cafes`, `hotels`, `guesthouses`, `resorts`, `hospitals`, `pharmacies`, `bus_stations`, `airports`, `shopping`, `entertainment`, `toilets`, `atms`. Matching uses actual OSM tags in configuration. Selected import categories take precedence when tags overlap; default specific precedence begins museums, religious sites, resorts and viewpoints. Categories reuse a matching existing slug/name and are never renamed or deactivated by imports.

Node positions and way/relation centers are validated. Missing names receive an explicit `OSM type ID` identity label and `osm_snapshot.missing_name=true`, not an invented attraction name. Missing fields remain null. Address, raw opening-hours expression, safe HTTP(S) website, phone, knowledge IDs and original tags are retained. Accessibility, email, cuisine and accommodation evidence remain in snapshot/tags. No reviews, ratings, photos, fees, visit durations or descriptions are fabricated. Raw OSM hours do not overwrite curated weekly hours or date exceptions; complete OSM-hours parsing is outside this phase.

External retrieval occurs outside database transactions. Writes use chunks of 200; new rows use batch upsert with the database OSM identity as concurrency backstop, existing rows use protected-field-aware updates. Slugs include deterministic OSM identity suffixes. A shared execution lock serializes imports. Repeating a run/job does not duplicate attractions. Chunk counters commit with their writes, so failure retains earlier committed chunks.

Every admin edit marks its submitted fields in JSON `curated_fields` transactionally. For legacy records with no external snapshot, verified/manual/ambiguous records, and values that differ from the previous snapshot, populated display fields are conservatively protected. Coordinates and coordinate provenance are protected together. Upstream absent values do not erase known data. Description, scores, fees, duration, images, activation, verified metadata and structured hours remain curated. Latest normalized `osm_snapshot`, raw tags and `last_synced_at` can refresh while protected display values remain unchanged.

`osm:sync` re-fetches a selected bounded scope with these protections. It is not a planet replication/diff implementation. A record missing from one response is not automatically deleted or deactivated. Admin review shows incomplete records and same-name duplicate candidates; similarity is not proof of duplicate identity.

## Commands, jobs and recovery

```bash
php artisan osm:import --city=Kathmandu --category=museums --dry-run
php artisan osm:import --city=Kathmandu --category=museums
php artisan osm:import --city=Pokhara --category=viewpoints
php artisan osm:import --city=Chitwan --category=nature
php artisan osm:import --city=Lumbini --category=religious
php artisan osm:import --destination=1 --lat=27.7172 --lng=85.3240 --radius=500 --category=atms --dry-run
php artisan osm:import --destination=1 --bbox=27.70,85.30,27.72,85.33 --category=cafes
php artisan osm:import --destination=1 --area=3600000000 --radius=5000 --dry-run
php artisan osm:sync --city=Kathmandu --category=museums
php artisan osm:import --retry=12
php artisan queue:work --timeout=75 --tries=3
```

Replace example destination/run/area IDs with real reviewed values. City commands may require disambiguation and do not guarantee a result count. Default execution queues the bounded import; `--inline` runs a small import synchronously. `--queue` is explicit default; using both flags fails. Repeat `--category` for several categories. `--country` defaults NP for city lookup. Dry-run may perform cached provider/cache writes but does not create destination/category/attraction/run/job records.

Run history records scope, operation, requester, destination, fingerprint, status, counters, attempts and heartbeat/start/finish timestamps. States are queued, running, retrying, succeeded, partial and failed. Counters are total/created/updated/protected/skipped/failed; protected is a subset of updated, not an extra total. Skipped malformed/duplicate elements result in partial status rather than a false complete success. Automatic retries are bounded; partial runs require deliberate retry as a new history entry. Worker timeout/failure updates durable status; stale running/retrying heartbeats can be recognized on another start of that scope. Keep history and failed-jobs evidence when diagnosing downtime.

CLI progress is summary/run status, not a prediction of provider completion percentage. The admin page polls committed status/counters. Recover by reviewing errors/scope, restoring provider/worker availability and retrying a bounded failed/partial run. Previously imported places remain readable. Do not reset tables or migration history.

## Storage and spatial decision

Two additive migrations add ten nullable attraction metadata fields plus a scalar active/latitude/longitude index and `osm_import_runs`. Existing OSM identity, source provider, JSON tags, freshness, category FK and slug constraints are preserved. MySQL checks enforce paired/ranged coordinates and paired valid OSM identity; preflight refuses invalid legacy rows instead of silently correcting them. SQLite tests do not certify MySQL CHECK/locking behavior.

Keep `DECIMAL(10,7)` coordinates as the single persisted coordinate representation for this phase. POINT/SRID 4326/spatial indexing was evaluated but deferred: nullable legacy coordinates and small bounded searches do not yet justify a second synchronized coordinate value. A scalar B-tree is not a spatial index. If later measurements justify POINT, define lon/lat axis ordering explicitly, verify actual MySQL SRID behavior, backfill safely, test every writer and EXPLAIN before rollout.

## Haversine and nearby contracts

`Haversine::meters(lat1,lng1,lat2,lng2)` validates finite latitude -90..90 and longitude -180..180. `kilometers(...)` divides meters by 1000. Identical coordinates yield zero. With angles in radians:

```text
a = sin²((lat2-lat1)/2) + cos(lat1) cos(lat2) sin²((lng2-lng1)/2)
c = 2 atan2(sqrt(clamp(a,0,1)), sqrt(max(0,1-a)))
d = 6371000 × c
```

Complexity is O(1) time and space per pair. The spherical mean-Earth approximation ignores terrain, road access, elevation, traffic and real transport speed. It cannot estimate road duration. Antipodal floating-point values are clamped to remain finite. Longitude periodicity handles crossing the dateline.

Nearby first applies a radius-derived latitude/longitude bounding box, with separate dateline and polar behavior, then native PHP Haversine ranking. Missing/invalid coordinates are excluded. Active destination/place and selected category filters apply before ranking. Complexity is O(k log k) ranking and O(k) memory after the bounded database prefilter; database work depends on table size/index selectivity. Results carry `distance_meters`, `distance_type=great_circle` and an explicit truncation flag. Truncated dense searches do not guarantee the global closest K beyond the candidate ceiling.

## Road routes and directed matrices

`RoutingService::route(array $coordinates,string $profile='driving'):array` returns meters/seconds, validated bounded GeoJSON LineString, validated legs, snapped waypoints, profile, provider, retrieval time and current caller coordinates/IDs. Multi-point routes retain submitted order. `DistanceMatrixService::matrix(...)` uses OSRM `/table/v1` with `distance,duration` annotations and returns ordered directed `distances` and `durations`, units, profile/source/time and caller coordinates/IDs.

Null cells are unreachable, not zero. Diagonal zero is valid. Dimensions, finite nonnegative metrics and consistent null distance/time cells are checked. `NoRoute`, `NoTable`, `NoSegment`, invalid geometry and unsupported profiles produce explicit errors. Providers unable to supply distance tables report unsupported data; no unbounded pairwise fallback or `fallback_speed` is used, and returned straight-line fallback cells are rejected. Matrix contracts are ready for future algorithms; no Nearest Neighbor, 2-opt or complete itinerary optimization is implemented here.

## Routes and permissions

All routes are in `routes/geographic.php`, included by `web.php`; JSON routes still use session/CSRF middleware.

| Endpoint | Permission and behavior |
|---|---|
| `GET /explore`, `/places/{attraction}` | Public source discovery by default, separate attraction-catalog selector/detail; active admin can inspect inactive attraction detail |
| `GET /source-places/{place}`, `/api/osm/places*` | Public imported/unreviewed source details and bounded local search/bounds/nearby; typed source identities never become attraction save IDs |
| `GET /api/places/search`, `/bounds`, `/nearby`, `/{attraction}` | Public local active catalog, validated bounded filters; 60/min throttle |
| `GET /api/geocode`, `/api/geocode/reverse` | Active traveler/admin, explicit submitted lookup; 10/min account route group plus shared provider budget |
| `POST /api/routes/calculate`, `/api/routes/matrix` | Active traveler/admin, CSRF, configured profiles and waypoint/cell limits; 10/min group throttle |
| `GET /app/saved-places` | Active traveler's own saved places |
| `POST/DELETE /app/saved-places/{attraction}` | Active traveler; own idempotent unique saved-place pair; 30/min write throttles |
| `GET /admin/geographic` | Active administrator; imports/history/destinations/review |
| `GET /admin/geographic/sources`, `/sources/{place}` | Active administrator; bounded source search and suitability review |
| `POST /admin/geographic/sources/{place}/promote` | Active administrator; explicit destination/category and confirmation; repeatable OSM-identity promotion preserves every existing attraction value |
| `POST /admin/geographic/categories` | Active administrator; explicit attraction-category creation |
| `POST /admin/geographic/imports` | Active administrator; 5/min import throttle |
| `GET /admin/geographic/imports/{run}` | Active administrator; bounded progress polling |
| `POST /admin/geographic/imports/{run}/retry` | Active administrator; failed/partial history only, 5/min |
| `POST /admin/geographic/destinations`, `PUT .../{destination}` | Active administrator; validated source/location data |
| `GET /admin/geographic/attractions/{attraction}/edit`, `PUT .../{attraction}` | Active administrator/policy; protected edits and activity log |

Never accept client-supplied actor IDs or arbitrary provider URLs/QL. Inactive accounts cannot reach paid/abuse-prone provider operations. Public map movement only queries the local database. Nominatim public-service autocomplete is not implemented; instant suggestions are local catalog searches.

## Attribution, policies and production alternatives

Interactive maps and place details retain visible [OpenStreetMap attribution](https://www.openstreetmap.org/copyright). OSM-derived databases are subject to ODbL, including applicable attribution/share-alike obligations when publishing/distributing adapted databases. Combining manual enrichment does not remove source licensing; distinguish curated display values from raw/source snapshots. Review the actual publication/database distribution model before redistribution. OSM does not supply freely reusable photos, third-party reviews or ratings.

Public demonstration providers have no assumed uptime, unlimited usage, commercial support or guaranteed dataset profile. Follow the selected providers' policies, including [Nominatim](https://operations.osmfoundation.org/policies/nominatim/), [tiles](https://operations.osmfoundation.org/policies/tiles/) and [Overpass resource sharing](https://dev.overpass-api.de/overpass-doc/en/preface/commons.html). Do not prefetch/scrape map tiles, suppress attribution, generate public-service autocomplete or split country-scale downloads into public requests.

For regional scale, use appropriately licensed regional `.osm.pbf` extracts and local tools such as Osmium to filter a reviewed region/category set, then consume a bounded normalized stream with the PHP importer, or deploy private Overpass/Nominatim/OSRM/tiles. Preserve OSM identity/version/source metadata and licensing through that pipeline. Do not download the global planet dataset for this application.

The local Nepal PBF path is now implemented: `php artisan osm:import NP` (alias of `osm:import-pbf NP`). It uses a disk-backed pyosmium helper and the shared normalizer/persistence rules. See [PBF import setup, preview, local files and resume](PBF_IMPORT.md). Implementation verification used synthetic fixtures only; no regional download or live import was executed.

## Verification and manual operations

Automated tests fake external HTTP and prevent stray requests. Haversine tests use known pairs/boundaries; normalizer cases cover categories/nodes/ways/relations/missing data; provider cases cover cache, shared pacing, retry, downtime, partial data, coordinate order, null matrices, profile/geometry/size failures and caller-ID isolation. Nearby tests use isolated fixtures for bounds/dateline/poles/filtering/order/truncation. MySQL integration evidence, browser interactions and actual live imports are reported separately in the completion report.

After configuration/migrations: start a queue worker; create/select a real destination; run a narrow category/radius dry-run; inspect counts and source/coordinate semantics; run the import; repeat to verify no duplicates; edit a displayed field as admin; sync and reopen to confirm it survives. Check `/explore` at desktop/mobile widths, list/cluster selection, explicit address lookup, location-permission denial, fullscreen/fit, road polyline/distance/duration, saved-place ownership, import polling/retry and local-list usability when providers/tiles fail. Report actual outcomes; do not claim a smoke succeeded when the network/provider was unavailable.

After updating Leaflet/Tailwind dependencies, restart `npm run dev` in the developer's own workflow. The task did not kill or replace an existing Vite process or remove `public/hot`; production-browser proof used a private isolated hot-file override. Public Overpass was unavailable in this verification window: bounded default/alternate POST and one small GET diagnostic timed out, leaving 0 real imported POIs. Provider error handling works, but successful real ingestion remains an acceptance limit until a provider is available.

## Reviewed planning catalog (2026-12-02)

The existing administrator attraction editor now manages weighted interests, sourced costs/durations, accessibility, coordinate review and structured weekly/date schedules. Raw OSM hours remain separate source evidence. Planning references have create/edit/deactivate screens under `/admin/geographic/references/{kind}` with policy/Form Request/service enforcement. The new additive migration is pending live application; it was exercised only in isolated storage. See [reviewed catalog contracts](PLANNING_CATALOG.md) and [current checks](PROGRESS.md).
