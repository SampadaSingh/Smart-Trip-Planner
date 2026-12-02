# OpenStreetMap GeoJSONSeq ingestion

## Original import setup (2026-12-01)

The setup notes below record the initial import implementation. The migration and country import subsequently ran; current read-only counts and discovery/review verification are in [PROGRESS.md](PROGRESS.md). No country import was repeated for the discovery step.

The corrected source exists at `storage/app/osm/nepal-places.geojsonseq` (6,201,646,912 bytes). A two-record sample confirmed GeoJSON Features with `properties.@type`, `properties.@id` and flat OSM tags. The complete dataset was not scanned/imported. Source files and the original PBF are untouched.

The additive migration is supplied but **not applied to the live database**. Apply it before importing:

```powershell
php artisan migrate --path=database/migrations/2026_12_01_154242_create_osm_place_catalog_tables.php
```

Preview (reads the full file; writes no database records):

```powershell
php artisan osm:import "storage/app/osm/nepal-places.geojsonseq" --country=NP --batch=500 --dry-run
```

Import when ready:

```powershell
php artisan osm:import "storage/app/osm/nepal-places.geojsonseq" --country=NP --batch=500
```

Absolute paths work too. The command runs synchronously; keep the terminal open. No queue worker or provider calls are needed. Batch size is 1–2000 (default 500); a separate 4 MiB payload budget flushes large batches early. Dry run performs no category/place/log/cache database writes, even before migration. Created/updated counters stay zero in dry run; eligible records are reported instead.

`osm:import NP` retains the PBF shortcut and `osm:import --city=...` retains bounded Overpass behavior. A file argument selects GeoJSONSeq. The existing `app:import-osm-data` scaffold is unchanged.

## Architecture and database

Attractions require destinations and contain reviewed planning data. This nationwide source also contains settlements/facilities without reviewed relationships. The requested new tables form an independently searchable source catalog. Import does not promote source places into attractions, replace the existing Explore UI, modify saved places/trip foreign keys or populate graph edges. Do not pass source place IDs as attraction IDs to planning/saved-place routes. Explore now defaults to clearly labeled source discovery. Administrators review sources at `/admin/geographic/sources` and explicitly assign a destination and attraction category before promotion. The existing unique OSM identity makes promotion repeatable without updating an existing attraction. See [current progress](PROGRESS.md) for fresh verification and remaining limits.

| Table | Storage |
|---|---|
| `place_categories` | Unique slug, name and timestamps; only categories in committed batches are inserted |
| `places` | Composite unique `(osm_type,osm_id)`; native name and indexed English/Nepali aliases; all multilingual names JSON; category/subcategory; decimal coordinates and representative provenance; address, source country/city, description/hours/contact fields; original tags and geometry JSON; geometry rank; optional OSM version/time; first-import and latest-sync timestamps |
| `osm_import_logs` | Source basename/bytes and streaming SHA-256, country/status, aggregate statistics, bounded line/reason samples, fatal error, start/heartbeat/finish timestamps |

Indexes cover native/English/Nepali name prefixes, country/name, category/ID, city/ID and latitude/longitude. MySQL CHECKs enforce ranges and positive node/way/relation identities. Geometry is JSON, not a claimed spatial index. Only these three tables are created. Rollback removes their imported contents; prefer forward corrections in production.

Services use the existing `app/Services/Geographic` convention:

- `OsmImportService`: streaming, identifiers, metadata, transactions, upserts, statistics and logs.
- `OsmCategoryMapper`: mapping from `config/osm-import.php`.
- `GeometryService`: shape/range/budget validation and representative positions.
- `PlaceSearchService`: local filters, autocomplete, pagination, bounds and MySQL distance ranking.

## Categories and source values

First configured match wins: cities/towns, villages/settlements, trekking destinations (huts, campsites, passes, trailheads, guideposts), accommodation, restaurants, cafés, museums, religious sites, historical sites, natural attractions, parks, viewpoints, tourist attractions, transportation, shopping, healthcare and financial services. Subcategory retains the matching OSM value.

Ordinary road/footpath tags are irrelevant unless independently tagged as a supported POI. No road network or hiking-route graph is imported. Preserve the PBF for future OSRM preparation.

Native names and all `name:*` strings are preserved. Missing names receive an explicit `OSM type ID` label. City uses `addr:city`, remaining NULL when unknown; no invented city association or reverse-geocoding occurs. Valid `addr:country` takes precedence over the command fallback; `--country` is not a clipping operation. Unknown hours, fees, descriptions, ratings/photos are not invented. HTTP(S) websites become actionable fields; original values remain in tags. This source-owned table refreshes on reimport; curated attractions remain untouched.

## Format and original identifiers

Require one Feature per line. RFC 8142 RS prefixes (`0x1e`), plain newline-delimited features and a final line without newline are accepted. Pretty-printed Features and FeatureCollections are not sequences. Oversized records are drained once without treating fragments as additional records. Limits default to 2 MiB per record, 20,000 geometry positions, eight nested collections and 50 error samples. Reason aggregates are bounded too.

Supported identities: `@type`/`@id`, explicit `osm_type`/`osm_id`, and Feature IDs such as `node/123`, `n123`, `w123`, `r123`. Osmium area IDs decode as `a246` → way 123, `a247` → relation 123. Numeric counters alone and absent original identity are rejected, never replaced with generated IDs.

If another export lacks IDs, re-export later with `--attributes=type,id,version,timestamp` or `--add-unique-id=type_id`. No export was run during implementation. See the [Osmium export manual](https://docs.osmcode.org/osmium/latest/osmium-export.html): default exports omit attributes and may include both line and area representations of one way.

## Geometry

Point, MultiPoint, LineString, MultiLineString, Polygon, MultiPolygon and GeometryCollection are supported. Longitude/latitude ranges are checked; lines need two points and rings need four points and closure. Point positions remain exact source coordinates (`osm_point`). Other geometries use longitude-unwrapped bounding-box midpoints (`osm_bbox_midpoint`), including dateline crossings. Collections prefer polygon over linear over point components. Representatives are approximate: not surveyed entrances, centroids or guaranteed internal points of concave/holed/multipart polygons. Full geometry remains available on details. Validation is structural, not topology/self-intersection repair.

## Repeat imports, failures and progress

Upserts preserve internal IDs and first-import timestamps. Source-owned fields refresh. For one source version, polygon geometry takes precedence over line geometry. Older known versions cannot overwrite newer known versions; absent versions leave source order authoritative. Missing objects are not deleted/deactivated. OSM change-file processing and absence-based synchronization need a separate coverage strategy.

Batches use short transactions. Fatal failure rolls back the current batch, marks the run failed and leaves previous commits intact. Resolve the cause and rerun: this path uses safe replay/upserts, not byte-offset resume. A hard kill may leave a running log with an old heartbeat; rerunning creates a new attempt. Host-local OS locks prevent overlapping commands on the same host; use one designated importer host when storage is not shared.

Statistics track records, eligible representations, created/updated rows, in-batch duplicate representations, irrelevant/invalid records, bytes and reasons. Updated means existing rows processed, not necessarily changed fields. Duplicate counters do not use an unbounded countrywide identity set. Output/heartbeat updates occur every 10,000 records, with heartbeat updates after persistence. Invalid records yield partial status and nonzero exit; ordinary irrelevant roads do not fail the scan. Fatal errors also exit nonzero. Hashing occurs in the streaming pass; source size changes are detected. Use a completed immutable snapshot.

## Local read-only APIs

All routes are throttled to 60 requests/minute, return OSM attribution and never call Overpass/Nominatim.

| GET endpoint | Inputs |
|---|---|
| `/api/osm/places` or `/api/osm/places/search` | `q`, category slug, exact source `city`, country, `locale=en/ne`, `page`, `per_page` |
| `/api/osm/places/autocomplete` | Prefix `q`, same filters; at most 20 suggestions |
| `/api/osm/places/bounds` | Required `south,west,north,east`, same filters; west > east crosses dateline |
| `/api/osm/places/nearby` | Required `latitude,longitude`, radius default 5000 m (1–50000), same filters |
| `/api/osm/places/{id}` | Internal source place ID; full geometry, tags and contacts |

Lists omit large geometry/tag payloads, eager-load categories and use simple pagination (`has_more`) without whole-result counts. Maximum page size 100, page 10,000. All names are retained; English/Nepali aliases are searchable. Prefix queries can use indexes; infix matching may scan. No country-scale benchmark is claimed.

MySQL nearby uses indexed bounding prefilters, clamped spherical distance, exact radius filtering and distance/ID ordering before pagination. Candidate truncation does not hide closer records. Distances are great-circle estimates, not driving distances. SQLite fixtures use native PHP Haversine and flag truncation over 2,000 candidates; MySQL integration tests exercise the actual SQL path. Tune spatial/index strategy from measured workloads and query plans.

## Attribution

Retain `© OpenStreetMap contributors`, link to [OSM copyright/licensing](https://www.openstreetmap.org/copyright), and honor applicable ODbL attribution/share-alike obligations when publishing/distributing derived databases. API responses contain credit; consuming Blade/Leaflet views must retain visible attribution. OSM tags do not grant third-party photo/review reuse rights.

## Complete changed-file inventory for this increment

New files:

- `database/migrations/2026_12_01_154242_create_osm_place_catalog_tables.php`
- `config/osm-import.php`
- `app/Models/Place.php`, `app/Models/PlaceCategory.php`, `app/Models/OsmImportLog.php`
- `app/Services/Geographic/OsmImportService.php`, `OsmCategoryMapper.php`, `GeometryService.php`, `PlaceSearchService.php`
- `app/Http/Controllers/OsmPlaceController.php`
- `app/Http/Requests/Geographic/LocalPlaceSearchRequest.php`
- `tests/Fixtures/osm-places.geojsonseq`
- `tests/Feature/OsmGeoJsonImportTest.php`, `tests/Feature/LocalPlaceSearchTest.php`
- `tests/Integration/MySqlOsmPlaceCatalogTest.php`
- `docs/OSM_GEOJSON_IMPORT.md`

Modified files:

- `app/Console/Commands/ImportOsmPlaces.php`: file dispatch, batch validation, progress; PBF/Overpass compatibility retained.
- `routes/geographic.php`: independent source-catalog API routes.
- `tests/Feature/PbfImportTest.php`: positional argument renamed to `file`, preserving shortcut behavior.
- `docs/ARCHITECTURE.md`, `docs/DATABASE_DESIGN.md`, `docs/GEOGRAPHIC_SERVICES.md`, `docs/PROGRESS.md`: implementation links and boundaries.

Existing PBF implementation, the user-created `ImportOsmData` scaffold and unrelated pending work were preserved. No new package/frontend framework was added.

## Verification results (2026-12-01)

- Full PHP regression suite: **260 tests, 1,144 assertions passed** (9.505 seconds). This includes **44 GeoJSONSeq/local-search tests** and the pre-existing planning, auth, PBF, Overpass and geographic tests.
- Separate native MySQL fixture: **1 test, 16 assertions passed** (3.202 seconds). A guarded generated `smart_trip_planner_osm_test_*` schema exercised migration/upsert/JSON/distance SQL/indexes and rollback/recreate of the new tables. Only generated fixture schemas were written; they were retained for inspection.
- Scoped Pint and `git diff --check`: passed. All six local source-catalog routes were verified registered.
- Tests cover malformed JSON, missing identity/coordinates, coordinate ranges, all supported geometries, polygon retention across duplicate line representations, OSM area ID decoding, multilingual names/search, category mappings, skipped roads, bounded diagnostics, oversized-line recovery, repeated imports, first-import timestamps, database-batch rollback, dry-run database preservation, local filters/pagination/details/nearby and invalid search input.
- Read-only live schema checks confirmed the three new tables are absent. No live migration or source import was executed. No whole-country memory/time benchmark, multi-host concurrency proof, browser consumer UI or automatic promotion to reviewed attractions is claimed.
