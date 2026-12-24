# Database design and migration proposal

## Trip and itinerary tables as implemented

Updated 2026-12-24. This section describes the current code. The dated notes and proposals below it are history; where they differ, this section applies. Behaviour is in [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md).

```mermaid
erDiagram
    USERS ||--o{ TRIPS : owns
    USERS ||--o{ SAVED_PLACES : "wish list"
    TRIPS ||--o| TRIP_PREFERENCES : has
    TRIPS ||--o{ TRIP_DESTINATIONS : covers
    TRIPS ||--o{ TRIP_DAY_AVAILABILITIES : "day windows"
    TRIPS ||--o{ TRIP_ATTRACTION_PREFERENCES : "Saved choices"
    ATTRACTIONS ||--o{ TRIP_ATTRACTION_PREFERENCES : chosen
    ATTRACTIONS ||--o{ SAVED_PLACES : saved
    TRIPS ||--o{ GENERATION_RUNS : requests
    TRIPS ||--o{ ITINERARY_VERSIONS : history
    GENERATION_RUNS |o--o| ITINERARY_VERSIONS : "result_version_id"
    ITINERARY_VERSIONS ||--o{ ITINERARY_DAYS : has
    ITINERARY_DAYS ||--o{ ITINERARY_STOPS : orders
    ITINERARY_VERSIONS ||--o{ ITINERARY_ROUTE_SEGMENTS : has
    ITINERARY_VERSIONS ||--o{ EXPENSE_ESTIMATES : has
    ITINERARY_STOPS ||--o{ VISIT_RECORDS : progress
```

`trips` and the trip-owned `trip_interests` and `trip_transport_modes` hold the rest of the planning inputs.

| Column | Values or role |
|---|---|
| `trips.status` | `draft`, `planned`, `completed`. Upcoming and current come from dates; `archived_at` and `deleted_at` record removal |
| `trips.input_revision` | Raised only by planning inputs |
| `trips.start_location_text`, `end_location_text` | Full address as chosen; coordinates in `start_/end_latitude` and `_longitude` |
| `generation_runs.status` | String: `queued`, `processing`, `completed`, `failed`, `cancelled`. An impossible plan is `failed` with `diagnostics.outcome = infeasible` |
| `generation_runs.stage` | `planning_routes`, `selecting_activities`, `scheduling`, `validating`, `saving` |
| `generation_runs` (other) | `input_revision`, `idempotency_key`, `input_snapshot`, `result_version_id`, `failure_reason`, `job_id`, `attempts`, `attempt_token`, `lease_until` and timing columns |
| `itinerary_versions.status` | `draft`, `active`, `superseded`. The generated `active_trip_id` is unique, so one active version per trip |
| `itinerary_versions.version_reason` | `initial`, `regenerated`, `manual_edit`, `replan` (sync). `demo` exists in the schema and is unused |
| `itinerary_versions.algorithm_summary_json` | Saved evidence: timeline, days, points, locks, visit lengths, coverage notes, `unplaced`, `removed_by_you` |
| `itinerary_stops.status` | `planned`, `in_progress`, `completed`, `skipped`; `unavailable` exists in the schema |
| `trip_attraction_preferences` | `preference_type` (`must_visit`, `preferred`, `excluded`), `is_selected`, `stop_order`, `visit_date`, `notes` |

A version's input revision is read from the run that produced it; versions have no revision column of their own. Edits and syncs also record a `completed` run, so every version has one.

Generation state (2026-12-23): `generation_runs` gains `job_id`, `stage`, `failure_reason`, `queued_at`, `heartbeat_at` and `failed_at`. `status` is a string: queued, processing, completed, failed or cancelled. An impossible plan is `failed` with `diagnostics.outcome = infeasible`.

Persisted generation (Step 5, 2026-12-02) adds `generation_runs` with immutable revision/evidence, deduplication, worker lease and status, diagnostics and a unique nullable result-version reference. `itinerary_versions.active_trip_id` is a generated nullable unique key for active rows. Versions reuse the existing days, stops, route segments, estimates and algorithm records. Origin/finish landmarks are transport stops, so route legs retain their existing stop foreign keys. The additive migration is applied on the configured local MySQL database. See [the migration and seed record](PROGRESS.md#step-5-migration-and-kathmandu-pilot-seed-2026-12-02).

Earlier migration follow-up (2026-12-02): on explicit user request, the reviewed-catalog and trip-draft additive migrations were applied to local `smart_trip_planner` on MySQL 8.0.46 after scoped backup/isolated restore verification. At that checkpoint there were **47 base tables and 32 applied migrations**. Existing data in the 12 checked catalog/trip/destination tables matched original-column digests; source count was 141,626. New tables, columns, unique stop order and foreign keys passed post-migration checks. See [deployment evidence and backup scope](PROGRESS.md).

Current checkpoint (2026-12-02): the configured live MySQL database has 45 tables and 30 applied migrations, including the independent source catalog (`places`, `place_categories`, `osm_import_logs`). Source discovery/review is implemented. No live schema or catalog writes were performed during the reviewed-planning step. The following historical baseline paragraphs retain their original dates; the current checkpoint and [PROGRESS.md](PROGRESS.md) take precedence.

Reviewed-planning increment: `2026_12_02_104758_extend_reviewed_catalog_planning_metadata.php` is an additive migration **prepared and tested only in isolated storage; not applied live**. It adds nullable fee basis/source notes, duration source notes, coordinate review notes/date, structured-hours status/timezone/source/date, nullable attraction-tag weights, interval order/all-day/overnight columns on the existing hours/exception tables, explicit transport routing profiles and rate fare-basis/verification fields. Existing tag associations keep unknown weights; existing hours remain unreviewed. Weekly/date uniqueness includes interval order, retaining existing IDs and foreign keys. Rollback refuses loss of reviewed metadata or expanded schedules. See [planning contracts and workflow](PLANNING_CATALOG.md).

Trip-draft increment (Step 3, 2026-12-02): `2026_12_02_113206_add_trip_draft_selections_and_windows.php` is additive and **tested only in isolated SQLite/MySQL storage; not applied live**. It implements ordered `trip_destinations` (unique trip/destination and trip/sequence) and per-date `trip_day_availabilities` (unique trip/date, local start/end and rest-day flag). The primary `trips.destination_id` and default daily hours remain authoritative for their original roles. Existing `trip_attraction_preferences` keeps its priority/notes/IDs and gains `is_selected` (false for legacy rows) and nullable `stop_order`, unique per trip when non-null. No parallel source-place selection or itinerary table is introduced. Rollback refuses populated new input data. The application validates 1–90-day drafts, coordinate pairs, supported choices, priorities and per-date bounds and locks the parent trip before revisioned mutation. Account defaults copy into existing trip-owned preferences/pivots; later account edits do not update drafts. DELETE soft-archives; restore retains choices and both actions increment the expected revision. See [actual results](PROGRESS.md).

Historical geographic checkpoint (2026-12-01): the approved **Phase 4 — Geographic Services** additive migrations are applied to `smart_trip_planner` on MySQL 8.0.46: **42 tables / 29 applied migrations**. Backup/isolated restore matched the prior 41-table baseline; both new attraction CHECKs are enforced. A live user credential/token/timestamp change was detected during the comparison window and is reported separately rather than claimed preserved or restored. Other durable rows matched. See [exact database verification and limitations](PHASE_4_GEOGRAPHIC_REPORT.md). Earlier counts below describe historical baselines; other later-phase proposals remain unimplemented.

Geographic additions reuse existing destination coordinates/provenance, attraction OSM identity/source/tags/freshness/category, structured hours and saved places. Added attraction fields: nullable `subcategory`, `address`, raw `opening_hours`, `website`, `phone`, `wikidata_id`, `wikipedia`, `coordinate_source`, JSON `curated_fields` and `osm_snapshot`. A scalar `(is_active,latitude,longitude)` index supports bounded queries; MySQL checks reject invalid/half coordinate or OSM identity pairs. Preflight refuses invalid legacy rows. `osm_import_runs` adds durable scope/status/fingerprint/counter/heartbeat history with nullable requesting-user and destination FKs. Existing OSM composite uniqueness is retained. No POINT/PostGIS table or duplicate source/category columns are introduced. See [storage and synchronization rules](GEOGRAPHIC_SERVICES.md).

## 1. Current schema versus proposed schema

Phase 4 note: the Tailwind conversion performs no migrations, seeding or account changes. Schema remains 41 tables / 428 columns / 27 applied migrations. The separately requested local account seeder remains documented in PROGRESS; styling work does not reset those accounts.

The configured `mysql` connection now authenticates to **MySQL 8.0.46**. At the start of Phase 2, the intended `smart_trip_planner` database was absent (1049); the server listed only its four system schemas. The missing database was created and populated from the 24 existing migrations, then backed up and upgraded with two new migrations. No credentials or configuration were changed and no prior application data was found or imported. The older MariaDB observations in `database/final-schema-design.md` do not describe this server.

There are now **27 migration files**, including the 24 original files, with 40 `Schema::create` declarations. The live database has **41 InnoDB tables**, **428 columns**, and **27 applied migrations** using utf8mb4_unicode_ci: 33 application tables including users and eight support tables. Phase 2 ended at 40 tables/423 columns/26 migrations. At Phase 3 start an existing account and session were present; the backup and migration preserved all original rows. No accounts or catalog data were seeded by Phase 3. SQLite feature tests and a separate MySQL integration suite cover different guarantees.

Accepted Phase 2 baseline: retain the existing normalized names and relationships, extending them with additive migrations. The alternative 25-table proposal merges categories/interests, transport/rates, selections, graph/stages/routes, estimates/actuals, and preferences. That alternative was not implemented; no consolidation or migration-history rewrite occurred.

### Implemented Phase 2 fields and integrity

`2026_12_01_082202_add_planning_foundations_to_trips_table` adds eight columns:

| Column | Type / default |
|---|---|
| timezone | VARCHAR(64), NOT NULL, Asia/Kathmandu |
| input_revision | INT UNSIGNED, NOT NULL, 1; server-managed, excluded from Trip mass assignment |
| route_type | ENUM(open, return_to_start), NOT NULL, open |
| end_location_text | VARCHAR(180), nullable |
| start_latitude, start_longitude | DECIMAL(10,7), nullable paired snapshots |
| end_latitude, end_longitude | DECIMAL(10,7), nullable paired snapshots |

`2026_12_01_082203_add_planning_constraints_to_trips_table` adds four named CHECKs: start/end pairs are both absent or both present and in latitude -90..90 / longitude -180..180; end_date >= start_date; input_revision >= 1. Explicit non-NULL predicates prevent SQL UNKNOWN from admitting half a coordinate pair. All four are verified ENFORCED=YES on the application MySQL database. Existing route_type enum restricts its two newly defined options. Existing unresolved addresses remain unresolved; no coordinates were invented.

Trip casts retain seven decimal places and expose input_revision as an integer. Defaults populate on persistence; input revisions do not yet auto-increment because no trip input-editing workflow exists. Application timezone remains UTC. IANA timezone and complete-trip input validation will be added with the later Form Requests; a VARCHAR column alone does not validate timezone names.

MySQL CHECK support requires at least 8.0.16; the migration refuses older non-enforcing versions. MariaDB's separate syntax/version path is present but not certified by this MySQL-only integration run. SQLite tests intentionally skip these ALTER CHECK statements and must not be used as evidence of database-level enforcement.

Destination provenance mapping is fixed for future catalog code: `verification_source` is the verification/source description, `source_url` is the link, and `verified_at` is its verification timestamp. No duplicate destination `source_name`/`last_verified_at` columns or catalog model were added in Phase 2.

### Implemented Phase 3 preference table

`2026_12_01_093253_create_user_interest_preferences_table` creates:

| Column | Definition |
|---|---|
| user_id | BIGINT UNSIGNED FK users.id, ON DELETE CASCADE |
| tag_id | BIGINT UNSIGNED FK interest_tags.id, ON DELETE RESTRICT |
| weight | DECIMAL(6,4), NOT NULL |
| created_at, updated_at | Laravel nullable timestamps |

Composite primary key (user_id, tag_id) prevents duplicate defaults. MySQL's user_interest_weight_check enforces weight BETWEEN 0 AND 1 and is verified ENFORCED=YES. Form Requests also reject out-of-range weights, more than four decimal places, inactive/missing references and duplicate IDs. SQLite enforces the FK/primary-key portions but skips the MySQL ALTER CHECK DDL.

User.defaultInterests is a belongsToMany relationship carrying weight/timestamps; UserPreference.defaultTransportMode uses the existing nullable transport FK. No separate pivot model or duplicate transport table was introduced. ProfileService atomically updates account/default currency, scalar preferences and explicitly submitted interests. Omitted optional selections preserve defaults; explicit empty selections clear them. Avatar storage remains omitted as optional, so no profile_image column or upload migration was added.

## 2. Existing migration inventory

All fields below summarize source declarations. Models now exist for User, UserPreference, Trip, InterestTag and TransportMode; this does not mean catalog CRUD or planning is implemented.

| Group | Existing tables | Key columns / relationships / constraints |
|---|---|---|
| Account (3) | `users`, `user_preferences`, `user_interest_preferences` | users email unique; role/active; phone/currency. Preferences user_id unique, pace/currency/indoor-outdoor, optional transport FK. New weighted default-interest pivot has user/tag composite PK and weight CHECK |
| Catalog (7) | `destinations`, `attraction_categories`, `interest_tags`, `attractions`, `attraction_tags`, `attraction_opening_hours`, `attraction_date_exceptions` | Destination parent FK and unique slug; attraction destination/category FKs, coordinates, fee/currency, duration, scores, source/OSM fields. Unique destination+slug and OSM type+ID; tag composite PK with nullable reviewed weight; weekday/date + interval-order uniqueness after the reviewed-planning migration |
| Transport/graph (4) | `transport_modes`, `transport_rates`, `graph_nodes`, `graph_edges` | Rates reference mode/destination and effective dates. Nodes reference attraction/destination; edges reference directed endpoints/mode, segment type, distance/time/cost/source and bidirectionality |
| Trip (5) | `trips`, `trip_preferences`, `trip_transport_modes`, `trip_interests`, `trip_attraction_preferences` | User-owned soft-deleted trips, destination/start/end catalog place, dates, local daily hours, budget, travelers, pace. Unique trip preference row and trip-attraction choice; transport/interest pivots have composite PKs |
| Trekking (2) | `trekking_routes`, `trekking_stages` | Region/start/end, difficulty/provenance; stages unique route+order, from/to/overnight attraction, walking metrics and notes |
| Itinerary (4) | `itinerary_versions`, `itinerary_days`, `itinerary_stops`, `itinerary_route_segments` | Unique trip+version, version+day number, day+stop order; scheduled timestamps, typed stops, travel/cost and route provider/status/geometry |
| Progress (2) | `visit_records`, `trip_disruptions` | Stop/user visit actions and actual duration; trip/version/reporter disruptions, delay and simulated flag |
| Expense (2) | `expense_estimates`, `expense_records` | Version/day estimated quantity/unit/total/source; trip/user actual amount/date/optional stop |
| Supporting (4) | `saved_places`, `occasion_events`, `algorithm_runs`, `admin_activity_logs` | Unique user+attraction; verified region/date events; algorithm diagnostics/cost/runtime/status; admin actions/entity references |

Eight support tables: `migrations`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`. Preserve Laravel-compatible names and configuration. `users.name` and `users.password` already fulfil the spec's conceptual full-name/password-hash fields; do not add duplicate columns.

## 3. Relationships and ER diagram

Diagram shows current relationships, including the implemented default-interest pivot, and the remaining proposed destination/day/run additions. Provider caches reuse existing storage and are not extra relational domain tables.

```mermaid
erDiagram
    USERS ||--o| USER_PREFERENCES : defaults
    USERS ||--o{ USER_INTEREST_PREFERENCES : weighted_defaults
    INTEREST_TAGS ||--o{ USER_INTEREST_PREFERENCES : default_weight
    USERS ||--o{ TRIPS : owns
    DESTINATIONS o|--o{ DESTINATIONS : parent
    DESTINATIONS ||--o{ ATTRACTIONS : contains
    ATTRACTION_CATEGORIES o|--o{ ATTRACTIONS : classifies
    ATTRACTIONS ||--o{ ATTRACTION_TAGS : tagged
    INTEREST_TAGS ||--o{ ATTRACTION_TAGS : describes
    ATTRACTIONS ||--o{ ATTRACTION_OPENING_HOURS : weekly
    ATTRACTIONS ||--o{ ATTRACTION_DATE_EXCEPTIONS : overrides
    TRIPS ||--o| TRIP_PREFERENCES : constraints
    TRIPS ||--o{ TRIP_DESTINATIONS : proposed_coverage
    DESTINATIONS ||--o{ TRIP_DESTINATIONS : required_region
    TRIPS ||--o{ TRIP_DAY_AVAILABILITIES : proposed_windows
    TRIPS ||--o{ TRIP_INTERESTS : interests
    INTEREST_TAGS ||--o{ TRIP_INTERESTS : weighted
    TRIPS ||--o{ TRIP_ATTRACTION_PREFERENCES : priority
    ATTRACTIONS ||--o{ TRIP_ATTRACTION_PREFERENCES : selection
    TRIPS ||--o{ TRIP_TRANSPORT_MODES : permitted
    TRANSPORT_MODES ||--o{ TRIP_TRANSPORT_MODES : selected
    TRANSPORT_MODES ||--o{ TRANSPORT_RATES : priced
    GRAPH_NODES ||--o{ GRAPH_EDGES : origin
    GRAPH_NODES ||--o{ GRAPH_EDGES : destination
    ATTRACTIONS o|--o{ GRAPH_NODES : location
    TREKKING_ROUTES ||--o{ TREKKING_STAGES : ordered
    ATTRACTIONS o|--o{ TREKKING_STAGES : endpoint
    TRIPS ||--o{ GENERATION_RUNS : proposed_jobs
    TRIPS ||--o{ ITINERARY_VERSIONS : history
    ITINERARY_VERSIONS ||--o{ ITINERARY_DAYS : dated
    ITINERARY_DAYS ||--o{ ITINERARY_STOPS : ordered
    ATTRACTIONS o|--o{ ITINERARY_STOPS : visit
    TREKKING_STAGES o|--o{ ITINERARY_STOPS : stage
    ITINERARY_VERSIONS ||--o{ ITINERARY_ROUTE_SEGMENTS : supported_legs
    ITINERARY_STOPS ||--o{ VISIT_RECORDS : progress
    TRIPS ||--o{ TRIP_DISRUPTIONS : reported
    ITINERARY_VERSIONS ||--o{ EXPENSE_ESTIMATES : planned
    TRIPS ||--o{ EXPENSE_RECORDS : actual
    USERS ||--o{ SAVED_PLACES : saves
    ATTRACTIONS ||--o{ SAVED_PLACES : saved
    DESTINATIONS o|--o{ OCCASION_EVENTS : verified_context
    TRIPS ||--o{ ALGORITHM_RUNS : measurements
    USERS ||--o{ ADMIN_ACTIVITY_LOGS : administrator
```

## 4. Proposed additive tables

The first addition, user_interest_preferences, is implemented in Phase 3. The other three remain proposals for their owning phases. All four additions would take the original 40-table baseline to 44 physical tables; the current live total is 41. No fixed table-count target overrides correctness.

| Table / phase | Proposed columns and purpose | Keys / integrity |
|---|---|---|
| `user_interest_preferences` / 3 — implemented | user_id, tag_id, weight DECIMAL(6,4), timestamps; reusable defaults for later trip choices | Composite PK(user_id,tag_id), users cascade, tag restrict, enforced 0..1 weight |
| `trip_destinations` / 7 | id, trip_id, destination_id, sequence, is_mandatory, minimum_days default 0; optional arrival/departure dates | Unique trip+destination and trip+sequence; positive order, nonnegative days; destination restrict; dates within trip |
| `trip_day_availabilities` / 7 | id, trip_id, date, starts_at TIME, ends_at TIME, is_rest_day; user input windows existing before generation | Unique trip+date; valid date range and hours. Initially one availability window per day; attraction split hours are separate |
| `generation_runs` / 9 | id, trip_id, requested_by_user_id, base_version_id nullable, result_version_id nullable, input_revision, idempotency_key, status, input_snapshot JSON, diagnostics JSON, algorithm_version, started_at, finished_at, timestamps | Unique trip+idempotency_key, trip+status index; all referenced versions must belong to trip; immutable input snapshot; controlled state transitions |

Use BIGINT UNSIGNED IDs/FKs and InnoDB/utf8mb4 after compatibility confirmation. `generation_runs` tracks an orchestration attempt; existing `algorithm_runs` tracks individual algorithm measurements. This distinction allows failed/infeasible attempts without inventing a successful itinerary.

## 5. Existing-table extensions by phase

| Phase | Proposed changes | Reason and migration constraints |
|---|---|---|
| 2 | `trips.timezone` VARCHAR(64), default Asia/Kathmandu; `input_revision` unsigned integer. Paired nullable start/end coordinate snapshots and end_location_text; explicit route_type (`open`/`return_to_start`) | Preserve UTC application clock; trip-local calendar interpretation. Existing text-only endpoints remain drafts until resolved; range and coordinate-pair validation |
| 2 | Standardize destination source mapping (existing verification_source/verified_at versus proposed source_name/last_verified_at) | Prefer mapping existing fields first; add missing source metadata only where needed; no duplicate silent authority |
| 3 | Optional profile_image; existing preference default transport editable; `user_interest_preferences` | Preserve user_preferences one-to-one and existing profile writes. Currency authoritative on users; preference currency mirrors it transactionally until a future explicit cleanup |
| 5 (minimum catalog implemented in Step 2) | Fee cost basis/source notes, duration evidence, coordinate review and structured-hours status/source/date; score freshness remains future work | Unknown is not free or always open. Retain single category plus interest-tag relation; do not add unnecessary category pivot |
| 5 (implemented in Step 2) | Weekly hours/exceptions have interval order and explicit closed/all-day/overnight semantics | Support split/overnight opening windows. Replace current attraction+weekday/date unique keys with attraction+scope+interval unique keys using an additive/backfilled migration, never edit old applied migration files |
| 7 | Trip lodging/meal/contingency allowances and basis fields in trip_preferences; per-day and destination tables above; optional selected trekking route FK | Store food per person/day and lodging per room/night with room count, transport party basis, selected route and accessibility requirements; no hotel booking entities |
| 7 (reference fields implemented in Step 2) | `transport_rates.fare_basis` (`per_person`/`per_vehicle`), existing base/fixed fare and verification; explicit mode-to-supported-provider profile | Current rate_method alone does not describe sharing. Preserve effective-dated rates rather than overwrite historical estimates |
| 9 | Version input/catalog/cost/provider snapshots and algorithm/config revision, generation_run link, diagnostics/feasibility status | Reproduce plans even if catalog/rates later change. Snapshot JSON stores evidence, not substitute relational ownership |
| 9 | Database guard for one active version per trip; itinerary_days unique version+date; day endpoint snapshots; stops stable logical key and `is_locked` | Lock parent trip during version creation/activation; verify generated nullable active-trip unique key or equivalent approach on actual DB before committing DDL |
| 9 | Route segments itinerary_day_id; endpoint kind, paired coordinate/label snapshots; nullable from_stop_id/to_stop_id for origin/final legs | A first/last leg has an endpoint outside the stop list. Require valid origin-to-stop, between-stops, or stop-to-end combinations; preserve direction/profile/units/provider time |
| 9 | Expand allowed algorithm measurement names for cosine/knapsack/nearest-neighbor/Haversine/grouping as needed | Preserve existing weighted_scoring/tsp_2opt/dijkstra/scheduler/replanning records and validation |
| 10 | Version lock/revision information on edit requests; stable stop identity carried across copies | Reorder creates a new validated draft version; unique day/order retained. Do not rely on client-supplied ownership |
| 11 | Trip-level reported location coordinate pair and occurred_at on disruptions or trip progress; visit record logical identity mapping to new versions | Existing visit_records requires a stop and cannot represent every trip-only location event. Completed facts remain tied to original version; copied plans reference them without duplicate actual costs |
| 12 | Weather evaluation evidence in version/run snapshots; optional external disruption reference | Forecast time, coverage/expiry, conditions and proposal reason; no permanent raw weather ingestion table needed initially |

Detailed column names, CHECK expressions, and backfills must be reviewed against live data during each phase. New required values are introduced nullable or with safe defaults, backfilled and verified, then constrained. Incomplete drafts can lack dates/budget/coordinates only if the approved draft contract and migration allow it; current trips require dates, so full draft incompleteness needs a deliberate nullable-column change in Phase 7.

## 6. Money, units, time, and unknown data

- Retain current DECIMAL money columns for storage compatibility. Read/write decimal strings and convert to integer minor units in PHP; for NPR use 100 minor units per rupee. Do not cast through binary floats. Only explicitly supported currencies may be accepted; no implicit FX conversion.
- Rate multiplication uses documented rounding to the nearest minor unit after quantity/basis expansion. Estimates persist quantity, cost basis, rate/source revision, unit and total. Integer-budget checks use the same rounded components shown to users.
- Separate estimates from actual expense_records. Actuals are trip facts independent of which itinerary is active; replanning uses actual spent plus outstanding commitments/remaining estimates without double counting completed items.
- Normalize provider distances to integer meters and durations to integer seconds internally. Convert at storage/display boundaries for current km/minute DECIMAL columns. Record matrix metric and provider profile explicitly.
- Travel dates/weekly hours are local to the trip/place timezone. Store absolute arrival/departure/progress timestamps in UTC and display in the trip timezone; keep local date/time availability inputs with that timezone. Default trip timezone is Asia/Kathmandu. Handle next-day closing times explicitly.
- NULL fee/duration/route data is unknown, not zero. Known free admission is zero. Missing required route/time/mandatory-cost data prevents a claim of fully verified feasibility; show incomplete evidence or infeasibility with actions.

## 7. Integrity and ownership rules

Database constraints where expressible:

- Unique email; one user preference and trip preference; unique saved place, trip selections, stage order, version number, day/date, stop order, and generation idempotency key.
- Foreign keys and matching types; date order, valid coordinate pairs/ranges, positive traveler counts, nonnegative fees/weights/durations, valid target combinations and supported statuses.
- At most one active version per trip, backed by database uniqueness after compatibility testing. Initial proposal is a generated nullable trip ID for active rows; application locks remain necessary.

Services/policies must additionally enforce rules ordinary row CHECKs cannot express:

- Every version/day/stop/route/expense/run belongs to the authorized trip; both leg endpoints belong to the version/day and chronological order claimed.
- Trip destinations and all daily windows fit dates; all mandatory destinations have required coverage; must-visit/excluded choices cannot conflict.
- Stops cannot overlap, exceed time windows, duplicate attractions unintentionally, erase locks/completed progress, or use unsupported transport.
- Promotion checks expected base version and input revision inside a trip-row lock. A stale proposal receives conflict feedback and is not silently activated.
- An itinerary route snapshot is immutable even when a provider response or reference edge changes. A cache hit never rewrites history.

Prefer deactivation of shared places, tags, rates, graph and trekking records. Current `nullOnDelete` or cascade relationships do not by themselves preserve all historical meaning; snapshots and service-level deletion restrictions must precede admin deletion features. No hard-delete or migration-reset command is included in this proposal.

## 8. Index and query plan

Reuse existing keys first, particularly trips(user_id,status,start_date), attractions(destination_id,is_active), unique destination slug/OSM identity, selection pivots, unique version/day/order, expense_records(trip_id,expense_date), and graph_edges(from_node_id,to_node_id,is_active).

Candidate indexes to validate with EXPLAIN and real queries:

- attractions(destination_id,category_id,is_active), coordinate bounding predicates, and tags(tag_id,attraction_id) reverse lookup.
- destinations(parent_id,is_active), graph_edges(from_node_id,is_active,transport_mode_id), itinerary_versions(trip_id,status).
- generation_runs(trip_id,status,created_at), trip_destinations(trip_id,sequence), itinerary_days(version,date), and estimates(version,category).

Do not index every column or claim a latitude/longitude B-tree is a GIS index. A bounding box plus native PHP Haversine refinement suffices for the curated dataset; verify antimeridian/polar behavior. No PostGIS, spatial extension, or extra graph database is needed.

## 9. Migration and compatibility gates

1. Restore the intended application's DB access without printing secrets; query server/version, engine, SQL mode, constraint flags, table/column/index/FK metadata, and migration ledger read-only.
2. Compare live schema against the original 24 migrations and every approved additive migration (27 files as of Phase 3), considering both historical proposals as context. Record drift; do not mark migrations applied or rewrite history to conceal it.
3. Take a recoverable backup before schema changes. Define and test additive/backfill migrations in a disposable database matching the approved engine/version.
4. Verify exact CHECK/generated-column/nullable unique/composite-FK syntax on that engine. Run existing tests plus database-specific concurrency and integrity tests; SQLite cannot certify these details.
5. Apply only the approved phase's forward migrations. Keep earlier data until backfill verification and any destructive cleanup receive separate explicit approval.

No migration may be assumed safe because an older proposal reported empty tables. No `migrate:fresh`, reset, rollback, drop, truncation, or live seed command was run against the application database in Phase 2. The two new migrations were rolled back and reapplied **only in a newly created, name-guarded disposable test database**, preserving a synthetic legacy trip and its migration ledger. A full baseline backup was restored into a separate verification schema and all 40 tables compared; details and protected artifact locations are in the Phase 2 report.
