# Phase 4 — OpenStreetMap and Geographic Services: implementation plan

Date: 2026-12-01, Asia/Kathmandu. Status: **approved implementation delivered; final automated/browser evidence recorded, real Overpass ingestion acceptance pending external availability**.

This plan follows the newly supplied Phase 4 geographic-services request and was prepared before implementation as requested. User approval now authorizes the geographic increments below. Historical discovery/baseline observations remain preserved; current implementation and actual database/provider/browser evidence are tracked in [the geographic report](PHASE_4_GEOGRAPHIC_REPORT.md).

## 1. Scope and numbering

The current roadmap calls the Tailwind conversion Phase 4, catalog work Phase 5 and geographic integrations Phase 6. Preserve those historical records. Identify this work as **Phase 4 — Geographic Services (2026-12-01 request)** and add a scope mapping to the maintained documentation after approval. This request controls its geographic scope; the older numbering does not authorize unrelated catalog, trip or optimization work.

Deliver an end-to-end geographic slice: required catalog models and minimal geographic administration, bounded OSM ingestion, local discovery, nearby calculations, interactive maps, geocoding, road routes and directed matrices. Include minimal save/unsave using existing storage, because its table exists but its application workflow does not. Do not implement trip generation, schedules, costs, recommendation scoring, Nearest Neighbor, 2-opt, weather or an assistant.

Keep Laravel 12, Blade, MySQL, Tailwind, vanilla JavaScript and native PHP. Add Leaflet and its clustering plugin through Vite. Do not install another starter kit, reinitialize the application or introduce a frontend framework.

## 2. Discovery and verified baseline

Read the product specification, full `design.md`, architecture, database design, algorithm design, roadmap, progress and earlier phase reports. Inspected existing migrations, routes, models, services, controllers, requests, authorization, Blade/CSS/JS and test setup. No repository or checked ancestor `AGENTS.md` was found. `docs/UI_IMPLEMENTATION.md` is absent and must be created during implementation.

| Finding | Evidence and consequence |
|---|---|
| Existing catalog tables | `database/migrations/2026_11_30_124319_create_destinations_table.php`, `2026_11_30_130731_create_attractions_table.php`, `2026_11_30_185001_add_planning_fields_to_attractions_table.php`. Extend these; do not create alternate place tables. |
| OSM identity and source fields already exist | Attraction migration lines 41–53 and 66: `osm_type`, `osm_id`, `source_provider`, `source_url`, JSON `osm_tags`, `last_synced_at`, `data_source`, `verification_status`, composite OSM unique key. Reuse all of them. |
| Existing category relationship | `category_id` references `attraction_categories`; `place_type` is required. Do not introduce a competing string `category` field or a new category pivot. |
| Required destination | Every attraction requires `destination_id`. Every import scope needs explicit or unambiguous destination assignment before persistence. |
| Catalog application layer absent | No Destination, Attraction or AttractionCategory models, management controllers/services or discovery routes currently exist. Add the minimum required for this geographic slice. |
| Existing saved-place and hours storage | Reuse `saved_places` and its unique user/attraction pair. Preserve structured weekly hours/date exceptions; raw OSM opening-hours expressions are separate evidence. |
| Current account/UI tree differs from reports | `routes/web.php` now exposes Breeze profile/dashboard flows while custom navigation and tests reference absent `traveler.profile`, `traveler.profile.update` and `account.password.*`. Many auth/frontend files are already modified or untracked. Preserve that work; no reset, checkout, staging or commit. |
| Earlier phase completion has limits | Reports document database/account completion and automated Tailwind checks, with browser visual acceptance pending. Those are historical records, not proof that the current dirty tree is healthy. |
| Database status not refreshed | Reports describe MySQL 8.0.46 and 27 applied migrations. This planning pass did not query the configured database; refresh engine, migration state, schema and row counts before DDL. |

### PHP baseline check

`php artisan test --compact`: **exit 1; 46 failed, 44 passed, 195 assertions, 19.54 seconds**. Missing route exceptions include `traveler.profile` and `traveler.profile.update`; rendered custom navigation also fails. This is a pre-implementation baseline. Do not attribute these failures to geographic code or hide them by removing tests.

`php artisan route:list --except-vendor`: **exit 0; 23 routes**. No geographic endpoints exist.

### JavaScript baseline check

`npm run test:ui`: **exit 0; 5 passed, 0 failed**. These are Node navigation behavior tests, not browser map tests.

### Production build baseline check

`npm run build`: **exit 0; Vite 6.4.6 build successful**. This establishes compilation only.

### Checks not executed

No MySQL integration run, live data import, live geographic API smoke test or browser/viewport check. Actual places imported by this request: **0**. Existing database place counts remain unverified. Build/test runs refreshed ordinary ignored build/cache artifacts; no application source was changed.

## 3. Phase 0 — documentation and supported APIs

Use the installed Laravel framework as the version-specific API reference. Verified available methods include:

- `Cache::remember($key, $ttl, Closure $callback)` — `vendor/laravel/framework/src/Illuminate/Cache/Repository.php:553`.
- Database-backed `lock($name, $seconds = 0, $owner = null)` — `Illuminate/Cache/DatabaseStore.php:340`.
- HTTP `timeout(int|float $seconds)`, `connectTimeout(int|float $seconds)` and `retry(array|int $times, Closure|int $sleepMilliseconds = 0, ?callable $when = null, bool $throw = true)` — `Illuminate/Http/Client/PendingRequest.php:635–664`.
- Eloquent `upsert(array $values, $uniqueBy, $update = null)` — `Illuminate/Database/Eloquent/Builder.php:1277`. MySQL unique constraints remain authoritative; upsert must not update protected fields.
- Queued `afterCommit()` — `Illuminate/Bus/Queueable.php:214`; HTTP `preventStrayRequests()` — `Illuminate/Http/Client/Factory.php:346`.

External references checked on 2026-12-01:

| Boundary | Allowed API and implementation reference |
|---|---|
| Map library | Use stable Leaflet 1.9.4 and its documented `L.map`, `L.tileLayer`, `L.marker`, `L.divIcon`, `L.polyline`, `fitBounds`, `invalidateSize`, `remove`. The default reference currently documents a 2.0 beta; use the [1.9.4 reference](https://leafletjs.com/reference-1.9.4.html). |
| Clusters | Follow the [official markercluster repository](https://github.com/Leaflet/Leaflet.markercluster), including `L.markerClusterGroup` and selected-marker visibility. Pin a compatible release after checking its package metadata. |
| Overpass | Server-generated, bounded `nwr` queries; normalize nodes and way/relation representative centers. Follow the [geometry](https://dev.overpass-api.de/overpass-doc/en/full_data/osm_types.html), [area](https://dev.overpass-api.de/overpass-doc/en/full_data/area.html) and [resource-sharing documentation](https://dev.overpass-api.de/overpass-doc/en/preface/commons.html). |
| Nominatim | `/search` with explicit output format and either free-form or structured input; `/reverse` with `lat`/`lon`. Use official [search](https://nominatim.org/release-docs/latest/api/Search/) and [reverse](https://nominatim.org/release-docs/latest/api/Reverse/) contracts, not deprecated `.php` paths. |
| OSRM | `/route/v1/{profile}/{longitude,latitude;...}` with GeoJSON geometry; `/table/v1/{profile}/{coordinates}` with distance/duration annotations. Preserve null/unreachable entries. Follow the [OSRM API](https://project-osrm.org/docs/v5.24.0/api/); do not use its trip service as an optimization shortcut. |
| Usage and attribution | Follow [Nominatim policy](https://operations.osmfoundation.org/policies/nominatim/), [tile policy](https://operations.osmfoundation.org/policies/tiles/) and [OSM copyright/ODbL](https://www.openstreetmap.org/copyright). Recheck provider-specific conditions at implementation/deployment. |

Verification: adapters and package imports must match these real APIs; add no speculative methods. Provider URLs are deployment configuration, never user-supplied request fields.

## 4. Increment A — restore a trustworthy baseline and prepare storage

1. Preserve and re-read current uncommitted changes before each edit. Trace current failing tests and absent routes to the actual controllers/templates. Make only compatibility repairs needed to preserve established account/workspace behavior alongside the newer changes. Do not replace authentication or weaken policies/tests. If resolving an intentional behavioral change requires a product decision, report that specific conflict before changing it.
2. Refresh read-only MySQL metadata and migration state without printing credentials. Check legacy coordinate pairs, OSM identities, slug conflicts and existing row counts. Take a private recoverable backup before applying additive migrations; verify upgrades and preservation on a generated isolated schema first.
3. Add `Destination`, `Attraction`, `AttractionCategory` and `OsmImportRun` models with explicit fillable fields/casts/relations. Use the existing saved-place relation for minimal favorites; a separate saved-place model is optional, not a second table.
4. Add only missing attraction metadata: nullable `subcategory`, `address`, raw `opening_hours`, `website`, `phone`, `wikidata_id`, `wikipedia`, plus `coordinate_source`, `curated_fields` JSON and `osm_snapshot` JSON. Preserve the existing `osm_tags` as original tags. `osm_snapshot` stores the latest normalized external values independently from displayed curated values, including provider timestamp/version when returned. Cuisine, accommodation, accessibility and other contact tags remain available through normalization/raw tags without unnecessary duplicate columns.
5. Preserve destination provenance as `verification_source`, `source_url`, `verified_at`. Destination coordinates already exist. Do not add OSM identity fields to destinations unless the resolved administrative identity requires persistence; if required, use additive nullable fields and an appropriate uniqueness rule.
6. Add an `osm_import_runs` table: requesting admin nullable for CLI, destination, operation/scope JSON, status, query fingerprint, counters, safe error summary, attempts, heartbeat/start/finish timestamps. States: queued, running, retrying, succeeded, partial, failed. Keep import progress separate from trip-bound `algorithm_runs` and infrastructure `failed_jobs`.
7. Retain coordinate `DECIMAL(10,7)` and existing OSM/slugs/category keys. Add paired-coordinate/range/OSM-type checks only after checking legacy data. Existing incomplete records must be reported or quarantined, never silently corrected or discarded. Add only query-supported indexes after EXPLAIN on MySQL.

Spatial decision: start with indexed scalar bounding predicates and PHP Haversine. Nullable coordinates and a modest catalog do not justify maintaining a second POINT value yet. Document POINT/SRID 4326/spatial-index tradeoffs and axis ordering; introduce it only if measured query plans justify the extra consistency and backfill work. A lat/lng B-tree is not a spatial index.

Copy references: `ProfileService.php:15–19` for transactions/authorization, `UpdateProfileRequest.php` for validated references, current role middleware, and the isolated-schema guards in `tests/Integration/MySqlAccountPreferencesTest.php:16–41`.

Verify: current regression suite is green or any unresolved intentional baseline conflict is explicitly blocked; isolated MySQL upgrade preserves all existing values/identities; invalid coordinates are rejected; no duplicate catalog/source columns or modified applied migrations.

## 5. Increment B — configurable geographic providers

Create `config/geographic.php` and safe `.env.example` entries for tile URL/attribution, approved Overpass/Nominatim/OSRM bases, identification, allowed profiles, timeouts, retry/backoff, quotas, cache TTLs and workload limits. Retain database cache/queue initially. No credentials in rendered configuration or logs.

Create focused classes under `app/Services/Geographic/`: `OverpassService`, `OsmTagNormalizer`, `GeocodingService`, `RoutingService`, `DistanceMatrixService`, later `OpenStreetMapImportService` and `NearbyPlacesService`. Expose provider replacement through configuration and small provider contracts only where useful; do not create a parallel integration stack for the same responsibility.

Public Nominatim: cache normalized requests, require explicit submitted searches, identify the application, and enforce **at most one outbound request per second across the entire application**, including CLI/queue/retries. Use shared database locks/rate state; per-user middleware alone is insufficient. Do not build public-service autocomplete, periodic geocoding or POI bulk discovery. Return a retryable response when busy rather than tying up web workers with long waits. Private providers can have separately configured policies.

All providers: bound connection/total time, response size, coordinates, search area and result counts; validate JSON shape before caching; handle 429/Retry-After, transient errors and bounded exponential backoff. Route retries through the same limiter. Reject unexpected redirects/hosts and never accept raw Overpass QL or arbitrary outbound URLs from the browser. Do not cache a provider failure as a successful empty result. Protect popular cache misses with shared locks.

Suggested initial application ceilings, to verify against each provider: one import worker/provider, 25 km radius, 1 square degree maximum import bbox, 5,000 elements per bounded query, 25 visible local results/page, 250 marker features/viewport, 10 route waypoints and 20 matrix locations/400 cells. Oversized areas require a smaller scope or regional-extract processing; truncated responses are not successful complete imports. These are proposed guardrails, not measured capacity or provider entitlements.

Suggested configurable TTLs: geocoding 24 hours, Overpass 1 hour, routes/matrices 1 hour, local searches 60 seconds. Cache keys include endpoint/provider/profile, ordered coordinates, filters, locale/options and catalog revision as applicable. Use a separate short TTL for genuine empty results. Preserve source and retrieval time; display cached age where relevant.

Verify with HTTP fakes: normalized requests/identification, coordinate order, cache reuse and isolation, cross-user provider budget, retries/timeouts/429/malformed/oversized responses, unsupported profiles and no stray requests. Reference the installed Laravel HTTP/cache signatures above.

## 6. Increment C — normalization, import and synchronization

1. Define an allowlisted OSM mapping for attractions, historic sites/monuments, museums, temples/religious sites, parks/gardens, viewpoints/natural sites, restaurants/cafes, hotels/guesthouses/resorts, hospitals/pharmacies, bus stations/airports, shopping, entertainment, toilets and ATMs. Map into existing category IDs and `place_type`; retain subcategory/raw tags and deterministic precedence when several tags match. Reference data provisioning is idempotent and must not rename/deactivate existing curated categories.
2. Accept exactly one geographic scope: city, bounded bbox, paired center/radius or administrative area. City resolution uses local destinations first, then an explicit Nominatim lookup. Disambiguate by country and returned administrative identity; ambiguous cities require a destination/area choice rather than silently selecting the first match.
3. Require a destination before persistence. Admins select one or create a minimal destination from actual resolved geographic data. CLI city imports can reuse or create an unverified destination from a unique resolution. Coordinate/bbox/area imports accept `--destination`; if resolution cannot assign a unique destination, fail clearly with that option. Never assign all results to an arbitrary nearest city. Overlapping imports retain an existing attraction's destination unless an administrator explicitly reassigns it.
4. Overpass supplies node coordinates or `out center` representative way/relation coordinates. Label coordinate provenance accurately: a node is an OSM point, not automatically a verified entrance; a center is not an entrance or guaranteed internal point. Skip/report invalid coordinate records, preserve valid incomplete records, and never invent a meaningful name/description. If a label is required, use an explicitly marked OSM identity label and flag missing name for review.
5. Normalize available address, hours, URL/contact, accessibility, cuisine/accommodation and knowledge references; missing values remain null. Permit only safe HTTP(S) links in the UI. Never import invented photos, scores, fees or visit durations. Keep raw opening expressions separate from curated schedules; parsing complete OSM hours into a scheduling engine is outside this phase.
6. Use OSM type/ID for exact deduplication and deterministic slug suffixes for same-name objects. Flag similar names/nearby differing OSM identities for review; do not merge a node and relation solely because they look similar. Preserve referenced record IDs.
7. Import in bounded chunks, upserting new rows and applying protected-field-aware updates to existing rows. Unique database keys remain the concurrency backstop. External requests happen outside transactions; each related chunk, snapshot update and committed run counters is transactional. Repeated jobs/imports are idempotent.
8. Every administrator edit protects submitted fields in `curated_fields` in the same transaction. Imported fields update only when importer-owned/unprotected and the new external value is present. For legacy manual, verified or ambiguous-origin records, conservatively protect populated fields before enabling sync. Existing source defaults alone do not prove importer ownership. Always preserve manual description, fees, duration, scores, images, activation, verified metadata and structured hours.
9. Store the latest external snapshot/tags/freshness even when displayed values are protected; surface differences for review. Empty upstream fields must not erase known values. Sync re-fetches a bounded selected scope and updates changed records; it is not a planet replication/diff service. Missing objects in one response are not automatically deleted/deactivated.
10. Detect Overpass error remarks, partial/truncated results, resource-limit failures and invalid batches. Preserve committed chunks, record skipped/failed counts, distinguish partial from succeeded, and support a safe retry/resume. Use a fingerprint lock to prevent overlapping identical runs and durable heartbeat/failure handling for interrupted workers. No raw credentials or unlimited provider payloads in logs.

Copy references: existing OSM unique key and slug constraint in the attraction migration; transaction pattern in ProfileService; Artisan command pattern in `app/Console/Commands/PromoteUserToAdmin.php`.

Verify: all node/way/relation/category cases, missing/invalid tags, collisions, repeat import, concurrent identity conflict, curated-field protection, incomplete sync, overlapping destinations, chunk rollback, partial provider failure and retry idempotency.

## 7. Increment D — commands, queue and administrator workflow

Add `ImportOsmPlaces` and `SyncOsmPlaces` commands with shared validated options:

```bash
php artisan osm:import --city=Kathmandu --dry-run
php artisan osm:import --city=Pokhara --category=museums --queue
php artisan osm:import --lat=27.7172 --lng=85.3240 --radius=5000 --destination=DESTINATION_ID
php artisan osm:import --bbox=27.65,85.25,27.80,85.40 --destination=DESTINATION_ID
php artisan osm:import --area=OSM_AREA_ID --destination=DESTINATION_ID --queue
php artisan osm:sync --city=Kathmandu --dry-run
```

Also support repeatable category options, country disambiguation, a bounded limit and existing-run retry. Report normalized scope, selected destination, cache/provider state, progress and created/updated/protected/skipped/failed totals. Return nonzero status for failure or incomplete results. Dry-run performs validation/optional bounded cached fetch and reports prospective changes without persisting places, categories, destination, import run or queued work. Explain any provider requests before execution in the output.

Create `ImportOsmPlacesJob`. Admin imports dispatch after the run transaction commits; larger CLI work must queue. Configure per-attempt job timeout below the queue reservation and above bounded provider timeout, with limited retries/backoff and shared provider throttling. Current database queue `retry_after` defaults to 90 seconds; do not allow duplicate overlapping processing through inconsistent timeouts. Queue-failure and stale-heartbeat recovery must leave a visible terminal/retry state.

Admin routes under existing `/admin` role/session middleware provide import form, safe status polling, history/detail, failed/partial retry, imported-place filters, missing/stale metadata review and duplicate candidates. Add minimal destination/attraction list/edit/deactivate screens and category selection required for enrichment. Use policies/Form Requests and record import/enrichment actions in existing `admin_activity_logs` where appropriate. Do not build transport, trekking, complete schedule editors or broader later-phase CRUD.

Verify: guests/travelers/inactive users cannot initiate imports or inspect privileged run details; validated selections cannot inject query text; dry-run changes no domain rows; queue dispatch happens after commit; run counts/status match committed data; admin edits persist after reopen and survive sync.

## 8. Increment E — Haversine and local discovery endpoints

Implement pure `app/Algorithms/Haversine.php`: finite coordinates, latitude -90..90, longitude -180..180; mean radius 6,371,000 meters; clamp rounding drift, handle identical/near-antipodal points, expose meters/kilometers. Formula:

`a = sin²(Δφ/2) + cos(φ1) cos(φ2) sin²(Δλ/2)`; `d = 2 R asin(sqrt(clamp(a, 0, 1)))`.

Complexity O(1) per pair. It estimates great-circle distance on a sphere and supplies no road/trail travel time.

`NearbyPlacesService` applies active/category/destination predicates and bounding-box SQL first, then precise PHP Haversine refinement, distance ordering and stable ID tie breaks. Support 500 m, 1/2/5/10/25 km; handle antimeridian/polar boxes and exclude missing coordinates without coercing them to zero. Do not load every attraction into PHP. Bound candidate work; paginate the correctly filtered/ranked set and explicitly signal when a dense area needs a narrower query rather than falsely reporting exhaustive results.

Add Form Requests and controllers for these same-origin JSON routes under web middleware, preserving session/CSRF semantics:

| Route | Access and behavior |
|---|---|
| `GET /api/places/search` | Rate-limited public active destination/attraction search, local database only, bounded pagination. |
| `GET /api/places/bounds` | Rate-limited public active viewport features, bounded area/count, category/destination filters and explicit truncation metadata. |
| `GET /api/places/nearby` | Rate-limited public active nearby places with `distance_meters` and `distance_type=great_circle`. |
| `GET /api/places/{attraction}` | Public active detail with provenance/freshness; inactive records are admin-only. Register fixed search/bounds paths before this binding. |
| `GET /api/geocode`, `GET /api/geocode/reverse` | Active authenticated account, explicit user action, per-account and shared provider limits; bounded provider parameters only. |
| `POST /api/routes/calculate`, `POST /api/routes/matrix` | Active authenticated account, CSRF, tight rate/cell/waypoint limits and configured profile allowlist. |
| `POST/DELETE /app/saved-places/{attraction}` | Active traveler, idempotent save/unsave for self only, existing unique pair; never accept a user ID from the client. |

Use named Laravel routes in Blade and pass endpoint URLs through component data. No Wayfinder generator or separate Sanctum/public provider proxy is required for this Blade stack. Keep public local discovery usable during provider outages. Use short revision-keyed caches and invalidate on imports/admin edits/deactivation; never cache one user's save state into public responses.

Verify: known coordinate pairs and edge cases, bbox boundaries, distance ordering, filters/pagination/limits, inactive visibility, owner-only saves, 422 validation, 403 authorization and 429 throttles. Add a Unit testsuite to `phpunit.xml`; it currently discovers Feature tests only.

## 9. Increment F — routing and matrices

`RoutingService` supports ordered two/multi-point road routes; returns validated GeoJSON, meters, seconds, leg data, snapped coordinates, configured profile, provider/source, retrieved time and status. Application tuples/Leaflet use latitude/longitude; OSRM and GeoJSON use longitude/latitude. Validate both inputs and returned geometry for ranges, finite values, type and bounded size.

`DistanceMatrixService` uses OSRM table for ordered directed distances and durations, preserving caller IDs/order and null unreachable cells. Cache by ordered points, source/destination selections and profile. Request distance support only where supported by the endpoint; report `NotImplemented` explicitly or use a strictly bounded road-route fallback for small requests. Never synthesize missing road distances/times from Haversine or OSRM `fallback_speed`.

Handle `NoRoute`, `NoTable`, `NoSegment`, invalid geometry, partial tables, timeout and unavailable/unsupported modes. Diagonal zero is valid; an unreachable off-diagonal entry is not zero. Expose only configured actual provider modes, initially driving if that is the deployed dataset. Do not rename a driving dataset to walking/cycling/public transit. Geometry preview is transient; no itinerary-version or trip mutation in this phase.

Verify with fakes: two/multi-point routes, asymmetric matrices, array dimensions/order, units, profile restrictions, missing cells, malformed geometry, caching, provider failures and explicit user-facing unreachable states. Prepare a typed/documented matrix contract for future optimization without implementing optimization itself.

## 10. Increment G — reusable map and discovery UI

Follow `design.md:1101–1138`, `1305–1313`, `1442–1460`, `1539–1547`, `1553–1610`, `1651–1673` and `2632–2653`. Copy the custom workspace and marketing layout patterns rather than the divergent generic auth scaffold. Retain Inter, existing brand green/deep-green/sky tokens, white surfaces, restrained borders and existing notice/form/button/empty-state styles in `resources/css/app.css`.

Create reusable Blade components under `resources/views/components/maps/`, a discovery page and place detail view, and geographic admin views. Reuse `layouts.workspace`, `layouts.traveler`, `layouts.admin`, existing public components and navigation. Add a proper CSRF token source for same-session JavaScript POSTs; the current workspace head has none.

Add modules under `resources/js/maps/`: `map-manager.js`, `markers.js`, `route-renderer.js`, `location-search.js` and a discovery controller if useful. Initialize through the existing `app.js` without replacing `initializeNavigation`. Lazy-load map assets on map pages; use idempotent initialization and explicit abort/listener/Leaflet removal on teardown. Keep selected IDs and URL/filter state coherent.

Deliver:

- Explicit submitted location search plus local instant suggestions; category/destination filters; search visible area; nearby radius; paginated attraction list, detail panel and save/unsave.
- Leaflet tiles with visible OSM attribution, zoom/pan, category icons/clusters, tooltips/popups, selected marker, fit-bounds, fullscreen via supported browser Fullscreen API with fallback, and user-triggered permission-based geolocation.
- List selection reveals the corresponding clustered marker; marker selection opens/selects corresponding list/details, including when detail must be fetched separately from the current list page.
- Bounds-driven local marker queries on controlled map interactions; debounced/abortable local fetches with stale-response guards. Never call Overpass from viewport movement. Honor truncation/zoom-in guidance.
- Explicit route-preview origin/destination and bounded additional stops, supported profile selector, sourced road geometry, estimated duration and road distance. Clearly separate nearby great-circle distance from road distance. No route optimization or saved itinerary controls.
- Loading, empty, permission-denied, offline/provider-unavailable, invalid/unreachable route and tile-failure states. Local listings remain usable when tiles/providers fail. Preserve the illustrative landing map's honest label unless it is deliberately replaced with a real reusable map.
- Safe DOM text for untrusted OSM values, safe URL protocols/rel attributes, keyboard-accessible list/details and focus handling. No unlicensed photo/rating placeholders.
- Desktop map/list split; stacked or switchable panels on small screens, usable expanding map, touch-sized actions, persistent attribution and no horizontal overflow.

Verify: Node behavior tests for map lifecycle/selection/stale fetch responses, rendered feature tests for forms/attribution/roles and native browser checks for actual Leaflet interactions. Apply widths 320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920 CSS pixels. Inspect keyboard, clustering, geolocation denial, fullscreen, route geometry, admin edit/reopen, errors and tile failure. Browser availability remains to be established; report any unverified check rather than treating DOM tests as visual proof.

## 11. Final verification and documentation

Run narrow tests as each increment lands, then the full regression suite, guarded isolated MySQL integration suite, Node behavior tests, build, scoped Pint, Blade compilation, route inventory and diff whitespace checks. Mock providers and use `Http::preventStrayRequests()` for deterministic correctness tests. Do not create a live API dependency in the automated suite.

MySQL checks must cover composite OSM identity enforcement, nullable/manual identities, JSON round trips, precision, additive populated upgrade, protected-field synchronization and concurrent duplicate/job behavior. SQLite is useful for feature coverage but cannot certify MySQL constraints, locks or query plans. Reuse the guarded generated-schema pattern; never point RefreshDatabase at the application database.

After implementation and configured provider identification, perform a small bounded live smoke import: dry-run first, then a narrow Kathmandu scope/category, repeat to prove no duplicates, then synchronization after a protected edit. Report scope, timestamp, actual totals and outcomes; do not promise a specific number of available OSM objects. Check a submitted forward/reverse lookup and a reachable road route/table separately. Avoid automated tile scanning; browser tile checks use ordinary human-scale viewing and provider policy. If live services are unavailable, retain the implementation/test evidence and mark those acceptance items unverified.

Update `docs/ARCHITECTURE.md`, `DATABASE_DESIGN.md`, `ALGORITHMS.md`, `DEVELOPMENT_PLAN.md`, `PROGRESS.md`; create `docs/UI_IMPLEMENTATION.md` and `docs/GEOGRAPHIC_SERVICES.md`. Record the numbering mapping without rewriting historical phase results.

`GEOGRAPHIC_SERVICES.md` must cover configuration, architecture/contracts, ingestion/category map, destination assignment, coordinate semantics, storage/curation and synchronization, commands/queue operations, API limits, cache keys/TTLs/invalidation, Haversine formula/complexity/limits, routes/matrices, service errors and freshness. Document ODbL attribution/share-alike considerations for OSM-derived databases and combined/redistributed data; manual curation does not remove source licensing. Photos/reviews/ratings need separate permitted sources.

Production guidance: public endpoints have no assumed availability/capacity guarantee. Document suitable hosted/self-hosted tiles, Nominatim, Overpass and OSRM, shared cache/lock/worker operation, HTTPS geolocation, provider identity, queue timeout/reservation supervision, backup/restore and data refresh. For larger geographic ingestion, use licensed regional PBF extracts and local filtering/processing (for example Osmium into a bounded normalized input consumed by the PHP importer) or a private Overpass instance. Do not stitch public requests into a global download.

The completion report will enumerate actual files, migrations/database target/preservation evidence, APIs, algorithms, import totals, UI/design results, every test command/result, failures, live/browser limitations and manual verification instructions.

## 12. Acceptance evidence and stopping boundary

| Required outcome | Evidence required before marking complete |
|---|---|
| OSM map, clusters and attribution | Real browser map rendering and list/marker interactions; responsive/keyboard checks. |
| Real POI ingestion into MySQL | Bounded live provider smoke, stored source/identity metadata, actual import counts. |
| Duplicate-free import and safe sync | Repeat import/unique constraint tests, protected administrator edit survives sync, partial failures retain committed records. |
| Administrator management/history | Role-denial tests, functioning import/status/retry and imported-record edit/reopen/review. |
| Local destination/attraction discovery and nearby | Database-backed filtered/paginated endpoint tests and usable UI; explicit great-circle labels. |
| Forward/reverse geocoding | Deterministic request/response/cache/failure tests plus separately reported live smoke. |
| Road route geometry, distance and duration | Coordinate/unit/profile/geometry tests and actual browser route preview; no invented fallback. |
| Distance/time matrices | Directed ordering/null-cell/cache tests; small live table smoke when available. |
| API downtime resilience | Local discovery remains accessible; failure/timeout tests and useful interface states. |
| Provider policy/performance | Shared provider throttle tests, bounded workloads, cache hit/invalidation tests and current configured usage policies. |
| Design and regressions | Existing regression baseline reconciled, full relevant suites/build pass, scoped browser design review. |
| Documentation | All requested documents updated with current behavior, evidence and honest verification limits. |

Approval authorizes increments A–G and final verification as one geographic scope, including narrowly necessary compatibility repairs and catalog support described here. It does not authorize destructive database commands, unrelated later-phase features or replacement of existing user work. Stop after this scope's completion report and wait for the user's next approval.
