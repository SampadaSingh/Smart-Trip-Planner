# Smart Trip Planner — Proposed Final Database Schema

**Status:** Proposal for review only. No migrations, models, application code, or database tables have been changed.

> **Proposal, not the current schema.** For what is implemented see [DATABASE_DESIGN.md](../docs/DATABASE_DESIGN.md#trip-and-itinerary-tables-as-implemented).

## 1. Design summary

The inspected XAMPP database is `smart_trip_planner`. It contains 40 tables: the 32 application tables listed in the task and eight Laravel support tables. All tables except `migrations` currently have zero rows; `migrations` contains 24 applied-migration records. `php artisan migrate:status` reports all 24 migrations as applied. The schema was inspected read-only through `information_schema`; `php artisan db:show` itself cannot complete because the MariaDB server lacks `performance_schema.session_status`.

The proposal has **17 application tables and 8 Laravel support tables: 25 physical tables total**. `users` is a shared application/authentication table and is counted once among the application tables. The eight support tables are `migrations`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, and `failed_jobs`.

The schema keeps destinations and attractions distinct, preserves relational trip and attraction data, keeps itinerary versions/days/stops, and removes graph-node duplication. Several closely related tables are combined using explicit type columns and foreign keys rather than replacing relationships with general-purpose JSON.

## 2. Proposed tables and columns

All IDs are `BIGINT UNSIGNED AUTO_INCREMENT` unless specified otherwise. All tables use InnoDB and `utf8mb4`. Laravel timestamps are `TIMESTAMP NULL` unless a field is explicitly defined otherwise.

### 1. `users`

Laravel authentication plus traveler/admin account and reusable scalar preferences.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `name` | VARCHAR(120) NOT NULL |
| `email` | VARCHAR(190) NOT NULL UNIQUE |
| `email_verified_at` | TIMESTAMP NULL |
| `password` | VARCHAR(255) NOT NULL |
| `remember_token` | VARCHAR(100) NULL |
| `role` | ENUM(`traveler`, `admin`) NOT NULL DEFAULT `traveler` |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `phone` | VARCHAR(30) NULL |
| `profile_image` | VARCHAR(255) NULL |
| `preferred_currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `default_travel_pace` | ENUM(`relaxed`, `balanced`, `packed`) NOT NULL DEFAULT `balanced` |
| `indoor_outdoor_preference` | ENUM(`indoor`, `outdoor`, `mixed`) NULL |
| `default_transport_option_id` | BIGINT UNSIGNED NULL; FK → `transport_options.id` ON DELETE SET NULL, added after `transport_options` is created |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Indexes: unique `email`; `role`; `is_active`; `default_transport_option_id`.

The transport preference is preserved from `user_preferences.default_transport_mode_id` as the user's reusable preferred rate/mode option. Map the old mode to a destination-neutral `transport_options` row with the same `mode_code`; if no such row exists, leave the default unset rather than choosing an unrelated destination rate. This is a forward migration dependency, not a true schema cycle: create the nullable column with `users` but defer its FK until the `transport_options` migration runs. Only auto-apply the default when it is active and valid for the trip destination; otherwise leave transport selection to the trip planner.

### 2. `destinations`

Hierarchical regions, cities, localities, and other destination-level locations.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `parent_id` | BIGINT UNSIGNED NULL FK → `destinations.id` |
| `name` | VARCHAR(150) NOT NULL |
| `slug` | VARCHAR(180) NOT NULL UNIQUE |
| `destination_type` | ENUM(`country`, `province`, `district`, `city`, `region`, `locality`) NOT NULL |
| `country_code` | CHAR(2) NOT NULL DEFAULT `NP` |
| `province`, `district` | VARCHAR(100) NULL |
| `description`, `best_season_notes` | TEXT NULL |
| `hero_image` | VARCHAR(255) NULL |
| `latitude`, `longitude` | DECIMAL(10,7) NULL |
| `source_name` | VARCHAR(180) NULL |
| `source_url` | VARCHAR(500) NULL |
| `last_verified_at` | DATE NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Indexes: `parent_id`; (`destination_type`, `is_active`); (`province`, `district`).

### 3. `place_taxonomies`

One lookup for administrator-managed attraction categories and reusable interest tags. `taxonomy_type` keeps the concepts distinct while sharing their identical lookup structure.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `taxonomy_type` | ENUM(`category`, `interest`) NOT NULL |
| `name` | VARCHAR(100) NOT NULL |
| `slug` | VARCHAR(120) NOT NULL |
| `description` | VARCHAR(500) NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Constraints: unique (`taxonomy_type`, `name`); unique (`taxonomy_type`, `slug`); unique (`id`, `taxonomy_type`) as the referenced key for type-safe composite foreign keys.

### 4. `attractions`

Curated points of interest, landmarks, transport hubs, trailheads, villages, and overnight places. Hubs and trekking places are attraction records with an appropriate `place_type`; this lets connections reference real locations directly without duplicate graph nodes.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `destination_id` | BIGINT UNSIGNED NOT NULL FK → `destinations.id` |
| `category_id` | BIGINT UNSIGNED NULL FK → `place_taxonomies.id`; referenced row must have `taxonomy_type = category` |
| `category_taxonomy_type` | ENUM(`category`, `interest`) NOT NULL DEFAULT `category`; paired with `category_id` in a composite FK |
| `name` | VARCHAR(180) NOT NULL |
| `slug` | VARCHAR(200) NOT NULL |
| `place_type` | ENUM(`attraction`, `viewpoint`, `village`, `cultural_site`, `trailhead`, `rest_point`, `accommodation`, `transport_hub`, `food_area`, `other`) NOT NULL |
| `description` | TEXT NULL |
| `latitude`, `longitude` | DECIMAL(10,7) NULL |
| `estimated_visit_minutes` | SMALLINT UNSIGNED NULL |
| `entrance_fee` | DECIMAL(10,2) NULL |
| `fee_currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `quality_score`, `popularity_score` | DECIMAL(5,2) NULL |
| `indoor_outdoor` | ENUM(`indoor`, `outdoor`, `mixed`, `unknown`) NOT NULL DEFAULT `unknown` |
| `difficulty_level` | ENUM(`easy`, `moderate`, `hard`, `unknown`) NOT NULL DEFAULT `unknown` |
| `accessibility_notes`, `seasonal_notes` | TEXT NULL |
| `image_path` | VARCHAR(255) NULL |
| `osm_type` | VARCHAR(20) NULL |
| `osm_id` | BIGINT UNSIGNED NULL |
| `source_provider` | VARCHAR(30) NOT NULL DEFAULT `osm` |
| `data_source` | VARCHAR(30) NOT NULL DEFAULT `osm` |
| `osm_tags` | JSON NULL; retained external source metadata, not relational application data |
| `last_synced_at` | TIMESTAMP NULL |
| `source_name` | VARCHAR(180) NULL |
| `source_url` | VARCHAR(500) NULL |
| `verification_status` | ENUM(`verified`, `needs_review`, `unverified`) NOT NULL DEFAULT `unverified` |
| `last_verified_at` | DATE NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Constraints/indexes: unique (`destination_id`, `slug`); unique (`osm_type`, `osm_id`); FK `destination_id` RESTRICT; CHECK `category_taxonomy_type = category`; composite FK (`category_id`, `category_taxonomy_type`) → `place_taxonomies` (`id`, `taxonomy_type`) RESTRICT; (`destination_id`, `is_active`); (`place_type`, `is_active`); `verification_status`; coordinate index if location search needs it. The CHECK and composite FK make a category-to-interest reference impossible in the database. MariaDB permits multiple NULLs in the OSM unique key, so attractions without an OSM identity are unaffected.

### 5. `attraction_tags`

Many-to-many attraction ↔ interest-tag relationship.

| Column | Type and constraints |
|---|---|
| `attraction_id` | BIGINT UNSIGNED PK part, FK → `attractions.id` ON DELETE CASCADE |
| `taxonomy_id` | BIGINT UNSIGNED PK part |
| `taxonomy_type` | ENUM(`category`, `interest`) NOT NULL DEFAULT `interest`; paired with `taxonomy_id` in a composite FK |

CHECK `taxonomy_type = interest`; composite primary key (`attraction_id`, `taxonomy_id`); composite FK (`taxonomy_id`, `taxonomy_type`) → `place_taxonomies` (`id`, `taxonomy_type`) ON DELETE RESTRICT; reverse index (`taxonomy_id`, `attraction_id`). The CHECK and composite FK prevent attaching a category as an interest tag.

### 6. `attraction_schedules`

Combines normal weekly opening hours and date-specific exceptions while retaining date/source verification fields.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `attraction_id` | BIGINT UNSIGNED NOT NULL FK → `attractions.id` ON DELETE CASCADE |
| `schedule_type` | ENUM(`weekly`, `exception`) NOT NULL |
| `day_of_week` | TINYINT UNSIGNED NULL; ISO 1–7 for weekly rows |
| `exception_date` | DATE NULL; required for exception rows |
| `weekly_day_key` | PERSISTENT generated nullable TINYINT UNSIGNED: day value only for weekly rows |
| `exception_date_key` | PERSISTENT generated nullable DATE: date value only for exception rows |
| `opens_at`, `closes_at` | TIME NULL |
| `is_closed` | BOOLEAN NOT NULL DEFAULT FALSE |
| `reason`, `notes` | VARCHAR(255) NULL |
| `source_url` | VARCHAR(500) NULL |
| `verified_at` | DATE NULL |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Constraints: CHECK that weekly rows have `day_of_week` and no `exception_date`, and exception rows have `exception_date` and no `day_of_week`; unique (`attraction_id`, `weekly_day_key`); unique (`attraction_id`, `exception_date_key`). PERSISTENT generated keys keep the two uniqueness rules enforceable even though the unused scope key is NULL.

### 7. `transport_options`

Each row is a transport option/rate profile (for example a local taxi estimate or a destination-specific bus estimate). This replaces separate mode and rate tables without storing selected options as JSON.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `option_code` | VARCHAR(80) NOT NULL UNIQUE |
| `name` | VARCHAR(120) NOT NULL |
| `mode_code` | VARCHAR(50) NOT NULL; examples: `bus`, `taxi`, `walking` |
| `description` | VARCHAR(500) NULL |
| `destination_id` | BIGINT UNSIGNED NULL FK → `destinations.id` ON DELETE SET NULL |
| `rate_method` | ENUM(`fixed`, `per_km`, `base_plus_per_km`, `per_person`) NOT NULL |
| `base_fare`, `rate_per_km` | DECIMAL(10,2) NOT NULL DEFAULT 0 |
| `minimum_fare` | DECIMAL(10,2) NULL |
| `fare_basis` | ENUM(`per_person`, `per_vehicle`) NOT NULL |
| `currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `effective_from`, `effective_to` | DATE NULL |
| `source_name` | VARCHAR(180) NULL |
| `source_notes` | TEXT NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Indexes: (`mode_code`, `destination_id`, `is_active`); (`effective_from`, `effective_to`). Use a new option row for a new effective rate rather than overwriting a rate referenced by an itinerary. `description` preserves the old mode description.

### 8. `trips`

Trip record plus one-to-one trip constraints currently spread across `trip_preferences`. Daily availability is a default for the trip; `itinerary_days` can override it for individual dates.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `user_id` | BIGINT UNSIGNED NOT NULL FK → `users.id` ON DELETE CASCADE |
| `title` | VARCHAR(180) NOT NULL |
| `trip_type` | ENUM(`city`, `intercity`, `hiking`, `trekking`) NOT NULL |
| `destination_id` | BIGINT UNSIGNED NULL FK → `destinations.id` ON DELETE SET NULL |
| `start_location_id`, `end_location_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE SET NULL |
| `start_location_text`, `end_location_text` | VARCHAR(180) NULL; manually entered label or trip-specific label for a linked place |
| `start_latitude`, `end_latitude` | DECIMAL(10,7) NULL |
| `start_longitude`, `end_longitude` | DECIMAL(10,7) NULL |
| `preferred_transport_notes` | VARCHAR(500) NULL; migrated from trip-level preferences |
| `start_date`, `end_date` | DATE NOT NULL |
| `timezone` | VARCHAR(64) NOT NULL DEFAULT `Asia/Kathmandu` |
| `daily_start_time`, `daily_end_time` | TIME NOT NULL DEFAULT `08:00`, `18:00` |
| `traveler_count` | SMALLINT UNSIGNED NOT NULL DEFAULT 1 |
| `budget_amount` | DECIMAL(12,2) NULL |
| `budget_currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `budget_flexibility` | ENUM(`strict`, `flexible`) NOT NULL DEFAULT `flexible` |
| `travel_pace` | ENUM(`relaxed`, `balanced`, `packed`) NOT NULL DEFAULT `balanced` |
| `indoor_outdoor_preference` | ENUM(`indoor`, `outdoor`, `mixed`) NOT NULL DEFAULT `mixed` |
| `max_daily_travel_minutes`, `max_travel_between_stops_minutes` | SMALLINT UNSIGNED NULL |
| `include_meal_breaks`, `include_rest_breaks` | BOOLEAN NOT NULL DEFAULT TRUE |
| `trekking_experience` | ENUM(`beginner`, `intermediate`, `experienced`) NULL |
| `trekking_difficulty` | ENUM(`easy`, `moderate`, `hard`) NULL |
| `max_walking_hours_per_day` | DECIMAL(4,2) NULL |
| `max_daily_distance_km` | DECIMAL(6,2) NULL |
| `rest_acclimatization_preference` | VARCHAR(100) NULL |
| `scenic_detours` | BOOLEAN NOT NULL DEFAULT FALSE |
| `status` | ENUM(`draft`, `planned`, `ongoing`, `completed`, `cancelled`) NOT NULL DEFAULT `draft` |
| `notes` | TEXT NULL |
| `created_at`, `updated_at`, `deleted_at` | TIMESTAMP NULL |

CHECK `end_date >= start_date`; for each endpoint, latitude/longitude must both be NULL or both be present, with latitude in -90..90 and longitude in -180..180. Indexes (`user_id`, `status`, `start_date`), (`destination_id`, `status`), and `trip_type`.

The optional attraction FK links a catalog location. The endpoint text/coordinate fields are trip-specific labels and coordinate snapshots or manually entered map-pin coordinates. For OSRM requests, use the stored coordinate pair when supplied; otherwise resolve coordinates from the linked attraction. A manually entered endpoint needs coordinates (entered/pinned by the user or obtained by a separately selected geocoding workflow) before routing. OSRM receives coordinates, not free-text names; this proposal does not add a geocoding service or another table.

The trip Form Request validates coordinate pairs and latitude/longitude ranges. Before an OSRM call, the routing service must resolve both endpoints to valid coordinate pairs; a text-only manual location is stored but cannot be routed until coordinates are supplied.

### 9. `trip_selections`

One relational table for the three per-trip selection relationships: interest weights, must/preferred/excluded attractions, and selected transport options. The FKs remain real FKs; this is not a polymorphic `type + id` pair.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `trip_id` | BIGINT UNSIGNED NOT NULL FK → `trips.id` ON DELETE CASCADE |
| `selection_type` | ENUM(`interest`, `must_visit`, `preferred`, `excluded`, `transport`) NOT NULL |
| `taxonomy_id` | BIGINT UNSIGNED NULL |
| `taxonomy_type` | ENUM(`category`, `interest`) NULL; set to `interest` only for an interest selection |
| `attraction_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE RESTRICT |
| `transport_option_id` | BIGINT UNSIGNED NULL FK → `transport_options.id` ON DELETE RESTRICT |
| `importance_weight` | DECIMAL(6,4) NULL; interest weight in 0–1 |
| `preference_level` | ENUM(`low`, `medium`, `high`) NULL |
| `notes` | VARCHAR(255) NULL |
| `created_at`, `updated_at` | TIMESTAMP NULL |

The enforced MariaDB CHECK is the three-branch predicate: (a) `selection_type = interest`, taxonomy ID is non-NULL, taxonomy type is `interest`, attraction/transport targets are NULL, and weight is non-NULL and between 0 and 1; OR (b) selection type is `must_visit`, `preferred`, or `excluded`, attraction ID is non-NULL, taxonomy ID/type and transport target are NULL, and importance weight is NULL; OR (c) selection type is `transport`, transport option ID is non-NULL, taxonomy ID/type and attraction target are NULL, and importance weight is NULL. This both requires exactly one valid target and matches its type. Composite FK (`taxonomy_id`, `taxonomy_type`) → `place_taxonomies` (`id`, `taxonomy_type`) ON DELETE RESTRICT enforces interest taxonomy type; direct FKs validate attraction and transport targets. Unique (`trip_id`, `taxonomy_id`), (`trip_id`, `attraction_id`), and (`trip_id`, `transport_option_id`) prevent duplicate non-NULL target selections; MariaDB permits multiple NULLs in unique keys, but the CHECK requires exactly one target in every row.

Laravel Form Requests mirror each CHECK branch with conditional `required_if`/prohibited rules, numeric `between:0,1` weight validation only for interests, `Rule::exists(...)->where('taxonomy_type', 'interest')` for interest targets, and ordinary `exists` checks for attraction/transport targets. Category validation uses `Rule::exists(...)->where('taxonomy_type', 'category')`. Conditional unique validation provides a field-level duplicate error; database unique keys handle concurrent submissions. The migration creates `place_taxonomies` and its composite unique key first, then creates `trip_selections` with nullable taxonomy columns and the composite FK; all referenced tables exist before their FKs are added. Laravel validation improves error reporting but is not a substitute for MariaDB's CHECK/FK/UNIQUE enforcement.

### 10. `trekking_routes`

Route-level description and verified source data. Ordered stages are rows in `travel_connections` with `segment_type = trek_stage`.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `destination_id` | BIGINT UNSIGNED NULL FK → `destinations.id` ON DELETE SET NULL |
| `name` | VARCHAR(180) NOT NULL |
| `slug` | VARCHAR(200) NOT NULL UNIQUE |
| `description`, `season_notes`, `permit_notes` | TEXT NULL |
| `start_attraction_id`, `end_attraction_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE SET NULL |
| `difficulty` | ENUM(`easy`, `moderate`, `hard`, `unknown`) NOT NULL DEFAULT `unknown` |
| `typical_days` | SMALLINT UNSIGNED NULL |
| `source_name` | VARCHAR(180) NULL |
| `source_url` | VARCHAR(500) NULL |
| `last_verified_at` | DATE NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Indexes: `destination_id`; `is_active`.

### 11. `travel_connections`

One edge/connection table for curated Dijkstra edges, persisted route results, and ordered trekking stages. Catalog endpoints use attraction references, including transport hubs, trailheads, villages, and viewpoints. A trip-specific route with a manually pinned endpoint stores its coordinate snapshot and `trip_id` on this same row; this supports persisted first/last legs without a new locations table.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `from_attraction_id`, `to_attraction_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE RESTRICT |
| `trip_id` | BIGINT UNSIGNED NULL FK → `trips.id` ON DELETE CASCADE; set for a route with a non-catalog/manual endpoint |
| `from_location_text`, `to_location_text` | VARCHAR(180) NULL; optional endpoint labels/snapshots |
| `from_latitude`, `to_latitude` | DECIMAL(10,7) NULL |
| `from_longitude`, `to_longitude` | DECIMAL(10,7) NULL |
| `transport_option_id` | BIGINT UNSIGNED NULL FK → `transport_options.id` ON DELETE SET NULL |
| `trekking_route_id` | BIGINT UNSIGNED NULL FK → `trekking_routes.id` ON DELETE RESTRICT; deactivate a route instead when its stages are referenced |
| `stage_order` | SMALLINT UNSIGNED NULL; required only for a trekking stage |
| `overnight_attraction_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE SET NULL |
| `segment_type` | ENUM(`road_vehicle`, `urban_walk`, `trek_access`, `trek_stage`, `local_exploration`) NOT NULL |
| `routing_status` | ENUM(`available`, `estimated`, `unavailable`) NULL; NULL for trekking stages |
| `distance_km` | DECIMAL(10,3) NULL |
| `duration_minutes` | DECIMAL(8,2) NULL |
| `estimated_cost` | DECIMAL(10,2) NULL |
| `currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `is_bidirectional` | BOOLEAN NOT NULL DEFAULT TRUE |
| `elevation_gain_m`, `elevation_loss_m` | INT NULL |
| `difficulty` | ENUM(`easy`, `moderate`, `hard`, `unknown`) NULL |
| `stage_notes`, `water_notes` | TEXT NULL; trekking-stage details |
| `route_geometry` | JSON NULL; only actual, sourced geometry |
| `routing_provider`, `routing_profile` | VARCHAR(100) NULL |
| `retrieved_at`, `last_verified_at` | DATETIME NULL, DATE NULL |
| `source_name` | VARCHAR(180) NULL |
| `source_url` | VARCHAR(500) NULL |
| `route_notes` | VARCHAR(500) NULL |
| `is_active` | BOOLEAN NOT NULL DEFAULT TRUE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

**Type rules:** `trek_stage` requires `trekking_route_id`, `stage_order`, and both attraction endpoints; it has no `trip_id` or `routing_status`, and has NULL route geometry because trail GIS is deferred. Every non-trekking segment requires NULL `trekking_route_id` and `stage_order`, and a non-NULL `routing_status`; stage-only fields (`overnight_attraction_id`, elevation, difficulty, `stage_notes`, `water_notes`) are NULL. For either endpoint, if its attraction FK is NULL, the row must have a `trip_id` and a complete coordinate pair; coordinate pairs are all-or-none and range-checked. A custom endpoint's coordinate snapshot is checked by the application against the owning trip's start/end fields. A catalog endpoint can use the attraction's current coordinates or a complete stored coordinate snapshot of the exact route request.

**Metric rules:** `available` requires both distance and duration; `estimated` requires at least one and marks it as approximate; `unavailable` carries no distance/duration and is excluded from graph weights. Costs are non-negative and optional. A Dijkstra run skips edges missing its selected weight. Trek-stage distance/duration may remain NULL when source data is unknown; such stages are not used in costed routing until measured or estimated. CHECK `from_attraction_id <> to_attraction_id` when both are non-NULL; CHECK distances, duration, costs, and coordinate ranges; CHECK all endpoint and segment-type rules above; when `routing_provider = OSRM`, require both complete endpoint coordinate pairs, a routing profile, and retrieval time to preserve the exact request. Unique (`trekking_route_id`, `stage_order`); indexes (`from_attraction_id`, `is_active`), (`to_attraction_id`, `is_active`), (`trip_id`, `routing_status`), (`segment_type`, `is_active`), and (`transport_option_id`, `is_active`).

OSRM is requested dynamically for previews and generation. When a result is accepted into an itinerary version, persist its metrics, provider/profile, retrieval time, and actual sourced geometry in an immutable `travel_connections` row; for a manually pinned endpoint, persist its trip ID and coordinate snapshot there as well. If routing fails, persist an `unavailable` row without fabricated zero metrics, or leave the optional incoming connection NULL and report the missing leg. Add a new row when a route result changes so older versions continue pointing to their original metrics. Geometry is optional and is never synthesized; trekking stages retain endpoints and distance/time/elevation/notes without requiring trail geometry.

`itinerary_stops.incoming_connection_id` is an FK, but matching a leg to itinerary order is cross-row logic and is validated in the itinerary service before a version is committed: `to_attraction_id` must equal the current selected attraction; `from_attraction_id` must equal the previous selected attraction-bearing stop in chronological day/order. For the first such stop, the origin must be `trips.start_location_id`, or the trip-scoped connection's from-coordinate snapshot must match the resolved trip start coordinates. If no leg is stored, the first stop may have NULL and the version records the unavailable/omitted leg. Meal, rest, custom, and other non-attraction stops have no incoming connection; the next attraction-bearing stop's leg starts from the previous attraction-bearing stop, skipping those schedule-only rows. `itinerary_versions.ending_connection_id`, when present, must run from the final attraction-bearing stop to the trip end location under the same checks. Reject mismatched direction, route scope, stop order, or trip ownership in the service; ordinary FKs cannot enforce these cross-row relationships.

### 12. `itinerary_versions`

An immutable generation/edit/replan snapshot. Algorithm summary values live here instead of a separate `algorithm_runs` table because one generation run creates one itinerary version.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `trip_id` | BIGINT UNSIGNED NOT NULL FK → `trips.id` ON DELETE CASCADE |
| `version_number` | INT UNSIGNED NOT NULL |
| `version_reason` | ENUM(`initial`, `manual_edit`, `replan`, `regenerated`, `demo`) NOT NULL |
| `status` | ENUM(`draft`, `active`, `superseded`) NOT NULL DEFAULT `draft` |
| `active_trip_id` | PERSISTENT generated nullable BIGINT UNSIGNED: `trip_id` when `status = active`, otherwise NULL; UNIQUE |
| `ending_connection_id` | BIGINT UNSIGNED NULL FK → `travel_connections.id` ON DELETE SET NULL; final leg to the trip's end location, if persisted |
| `total_estimated_cost` | DECIMAL(12,2) NULL |
| `currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `total_travel_minutes` | INT UNSIGNED NULL |
| `total_distance_km` | DECIMAL(10,2) NULL |
| `scoring_candidate_count` | INT UNSIGNED NULL; counts all ranked candidates, selected or not |
| `scoring_duration_ms` | INT UNSIGNED NULL |
| `scoring_normalization_method` | VARCHAR(60) NULL; identifies the exact factor normalization rule used |
| `weight_interest`, `weight_priority`, `weight_quality`, `weight_budget`, `weight_convenience`, `weight_pace`, `weight_season` | DECIMAL(6,4) NULL |
| `initial_route_cost`, `final_route_cost` | DECIMAL(12,3) NULL |
| `route_cost_metric` | ENUM(`minutes`, `kilometers`) NULL |
| `two_opt_swaps`, `two_opt_duration_ms` | INT UNSIGNED NULL |
| `dijkstra_calls`, `dijkstra_duration_ms` | INT UNSIGNED NULL |
| `scheduler_duration_ms` | INT UNSIGNED NULL |
| `scoring_status`, `two_opt_status`, `dijkstra_status`, `scheduler_status` | ENUM(`success`, `partial`, `failed`) NULL; per-algorithm run result |
| `generation_status` | ENUM(`success`, `partial`, `failed`) NOT NULL DEFAULT `success`; overall version generation result |
| `feasibility_summary` | TEXT NULL |
| `created_by_user_id` | BIGINT UNSIGNED NULL FK → `users.id` ON DELETE SET NULL |
| `created_at` | TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP |

Constraints: unique (`trip_id`, `version_number`); unique (`active_trip_id`); index (`trip_id`, `status`). MariaDB allows multiple NULLs in a unique key, so only one active row per trip can have the generated non-NULL key. A CHECK requires either all seven weights NULL when no scoring run is recorded (`scoring_candidate_count IS NULL`), or all weights non-NULL, within 0–1, and summing to 1 when a scoring run is recorded (including a zero-candidate run). Create or revise a version and promote it inside a database transaction: lock the trip row with `FOR UPDATE`, mark its old active version `superseded`, then create/update and activate the replacement. The generated unique key is the database backstop; the lock and transaction avoid concurrent promotion races. Do not rely on a pre-transaction "check then insert" alone.

### 13. `itinerary_days`

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `itinerary_version_id` | BIGINT UNSIGNED NOT NULL FK → `itinerary_versions.id` ON DELETE CASCADE |
| `day_number` | SMALLINT UNSIGNED NOT NULL |
| `itinerary_date` | DATE NOT NULL |
| `day_type` | ENUM(`travel`, `sightseeing`, `rest`, `trek_stage`, `mixed`) NOT NULL DEFAULT `mixed` |
| `title` | VARCHAR(180) NULL |
| `start_time`, `end_time` | TIME NULL; override trip defaults |
| `notes` | TEXT NULL |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Constraints: unique (`itinerary_version_id`, `day_number`); unique (`itinerary_version_id`, `itinerary_date`); unique (`id`, `itinerary_version_id`) as the referenced key that prevents a stop from pointing to a day belonging to another version.

### 14. `itinerary_stops`

Stores both the complete attraction candidate ranking for a version and its scheduled activities. Every candidate attraction receives one row with factor inputs, normalized scores, final score, and rank. Set `is_selected = true` and assign a day/order when a candidate is included in the itinerary; retain non-selected candidate rows with no day/order and a reason. This reuses the existing table and avoids a separate scoring-results table.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `itinerary_version_id` | BIGINT UNSIGNED NOT NULL FK → `itinerary_versions.id` ON DELETE CASCADE |
| `itinerary_day_id` | BIGINT UNSIGNED NULL; paired composite FK (`itinerary_day_id`, `itinerary_version_id`) → `itinerary_days` (`id`, `itinerary_version_id`) ON DELETE CASCADE |
| `attraction_id` | BIGINT UNSIGNED NULL FK → `attractions.id` ON DELETE RESTRICT |
| `incoming_connection_id` | BIGINT UNSIGNED NULL FK → `travel_connections.id` ON DELETE SET NULL |
| `stop_order` | SMALLINT UNSIGNED NULL; required for selected/scheduled rows |
| `stop_type` | ENUM(`attraction`, `meal`, `rest`, `transport`, `overnight`, `trek_stage`, `custom`) NOT NULL |
| `title_override` | VARCHAR(180) NULL |
| `planned_arrival`, `planned_departure` | DATETIME NULL |
| `visit_duration_minutes` | SMALLINT UNSIGNED NULL |
| `status` | ENUM(`planned`, `in_progress`, `completed`, `skipped`, `unavailable`) NULL DEFAULT `planned`; NULL for non-selected candidates |
| `actual_start_at`, `actual_end_at` | DATETIME NULL |
| `actual_duration_minutes` | INT UNSIGNED NULL |
| `is_selected` | BOOLEAN NOT NULL DEFAULT TRUE |
| `not_selected_reason` | VARCHAR(255) NULL |
| `is_optional`, `is_simulated` | BOOLEAN NOT NULL DEFAULT FALSE |
| `ranking_position` | SMALLINT UNSIGNED NULL |
| `interest_raw_value`, `priority_raw_value`, `quality_raw_value`, `budget_raw_value`, `convenience_raw_value`, `pace_raw_value`, `season_raw_value` | DECIMAL(10,4) NULL; factor input before normalization |
| `interest_score`, `priority_score`, `quality_score`, `budget_score`, `convenience_score`, `pace_score`, `season_score`, `suitability_score` | DECIMAL(6,4) NULL; normalized 0–1 factor values and final score |
| `notes` | TEXT NULL |
| `created_at`, `updated_at` | TIMESTAMP NULL |

CHECK selected rows have a day, stop order, and non-NULL progress status; every selected `attraction` candidate requires an attraction, ranking position, all raw/normalized factor values, and suitability score. Normalized factor and suitability scores are CHECKed within 0–1. Non-selected rows must be `stop_type = attraction`, have an attraction, ranking position, all factor values and exclusion reason, with no day/order/status/incoming connection. These predicates prevent unselected candidates from receiving itinerary days or stop orders. Both `attraction` and `trek_stage` stops require an attraction endpoint; a stop without an attraction cannot have an incoming connection. Unique (`itinerary_day_id`, `stop_order`), (`itinerary_version_id`, `ranking_position`), and (`itinerary_version_id`, `attraction_id`); indexes (`attraction_id`, `status`), `incoming_connection_id`, and (`itinerary_version_id`, `is_selected`). Meal/rest/custom/other non-geographic stops have no attraction or incoming connection; routing validation skips them and attaches each travel leg to the next attraction-bearing selected stop. A `trek_stage` stop points to the destination attraction and stage connection. The selected incoming connection owns its distance, duration, cost, provider, and geometry, so those values are not copied onto the stop. Each attraction candidate has a non-NULL ranking position and complete raw/normalized score snapshot; candidate ranking and score fields remain available whether selected or not.

### 15. `trip_events`

One event history for visit actions and reported disruptions. `itinerary_stops` retains the current stop state for efficient display; events retain the action/report history.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `trip_id` | BIGINT UNSIGNED NOT NULL FK → `trips.id` ON DELETE CASCADE |
| `itinerary_version_id` | BIGINT UNSIGNED NULL FK → `itinerary_versions.id` ON DELETE SET NULL |
| `itinerary_stop_id` | BIGINT UNSIGNED NULL FK → `itinerary_stops.id` ON DELETE SET NULL |
| `reported_by_user_id` | BIGINT UNSIGNED NULL FK → `users.id` ON DELETE SET NULL |
| `event_type` | ENUM(`visit_started`, `visit_completed`, `stop_skipped`, `location_updated`, `time_correction`, `delay`, `extra_visit_time`, `closure`, `transport_issue`, `weather_concern`, `other`) NOT NULL |
| `occurred_at` | DATETIME NOT NULL |
| `delay_minutes`, `actual_duration_minutes` | INT UNSIGNED NULL |
| `reported_location_text` | VARCHAR(180) NULL |
| `description` | TEXT NULL |
| `is_simulated` | BOOLEAN NOT NULL DEFAULT FALSE |
| `created_at` | TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP |

Indexes: (`trip_id`, `occurred_at`); (`itinerary_stop_id`, `event_type`).

### 16. `expenses`

Unified estimated and actual expenses. `expense_type` distinguishes projections from traveler-entered records.

| Column | Type and constraints |
|---|---|
| `id` | BIGINT UNSIGNED PK |
| `trip_id` | BIGINT UNSIGNED NOT NULL FK → `trips.id` ON DELETE CASCADE |
| `itinerary_version_id` | BIGINT UNSIGNED NULL FK → `itinerary_versions.id` ON DELETE CASCADE |
| `itinerary_day_id` | BIGINT UNSIGNED NULL FK → `itinerary_days.id` ON DELETE SET NULL |
| `itinerary_stop_id` | BIGINT UNSIGNED NULL FK → `itinerary_stops.id` ON DELETE SET NULL |
| `recorded_by_user_id` | BIGINT UNSIGNED NULL FK → `users.id` ON DELETE CASCADE |
| `expense_type` | ENUM(`estimated`, `actual`) NOT NULL |
| `category` | ENUM(`intercity_transport`, `local_transport`, `entrance_fee`, `activity`, `food`, `accommodation`, `permit`, `guide`, `miscellaneous`) NOT NULL |
| `description` | VARCHAR(255) NULL |
| `expense_date` | DATE NULL |
| `quantity` | DECIMAL(10,2) NOT NULL DEFAULT 1 |
| `unit_amount`, `amount` | DECIMAL(12,2) NULL / NOT NULL |
| `currency` | CHAR(3) NOT NULL DEFAULT `NPR` |
| `source_name` | VARCHAR(180) NULL |
| `is_assumption` | BOOLEAN NOT NULL DEFAULT FALSE |
| `created_at`, `updated_at` | TIMESTAMP NULL |

Database CHECK constraints require estimated expenses to have an `itinerary_version_id`, actual expenses to have both `recorded_by_user_id` and `expense_date`, and `amount`, `quantity`, and non-NULL `unit_amount` to be non-negative. Foreign keys validate referenced records; currency is stored per row and never converted or discarded by this schema. Laravel validation additionally ensures the referenced version/day/stop belongs to the same `trip_id`, the recorder is permitted to report the expense, and category/date fields are appropriate to the expense type. These cross-record ownership rules are application-enforced because ordinary CHECK constraints cannot inspect related rows. Indexes (`trip_id`, `expense_type`, `expense_date`), (`itinerary_version_id`, `category`), and `itinerary_stop_id`.

### 17. `saved_places`

User-level saved attractions remain separate from trip-specific preferences because a saved place is reusable across trips.

| Column | Type and constraints |
|---|---|
| `user_id` | BIGINT UNSIGNED PK part, FK → `users.id` ON DELETE CASCADE |
| `attraction_id` | BIGINT UNSIGNED PK part, FK → `attractions.id` ON DELETE CASCADE |
| `created_at` | TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP |

Composite primary key (`user_id`, `attraction_id`); reverse index (`attraction_id`, `user_id`).

## 3. Relationships

- `users` 1—many `trips`; `users` 1—many `saved_places`; each user optionally references one default `transport_option`.
- `destinations` 1—many child `destinations`; 1—many `attractions`.
- `place_taxonomies` category rows 1—many `attractions`; interest rows are related many-to-many through `attraction_tags`.
- `attractions` 1—many `attraction_schedules`.
- `destinations` 1—many destination-scoped `transport_options`; each option has a configured rate profile.
- `trips` many—many interest taxonomies, attractions, and `transport_options` through typed `trip_selections`.
- `trekking_routes` 1—many `travel_connections` where `segment_type = trek_stage`.
- `attractions` 1—many outgoing/incoming `travel_connections`; connections also reference an optional transport option. A trip may own trip-scoped connections for manually pinned endpoints.
- `trips` 1—many `itinerary_versions`; each version 1—many `itinerary_days` and candidate/stop rows; days 1—many ordered scheduled stops. Candidate rows not selected for the itinerary have no day.
- Each stop optionally references its attraction and the immutable `travel_connections` row used for its incoming leg; a version can reference its final leg to the trip end location.
- `trips` 1—many `trip_events` and `expenses`; events and expenses may also reference their version, day, or stop.

## 4. Old-to-new table mapping

| Existing table(s) | Proposed destination and field preservation |
|---|---|
| `users` | `users` (retain Laravel auth/profile/role/status fields and password-reset compatibility) |
| `user_preferences` | `users`: pace, default currency → `preferred_currency`, indoor/outdoor preference; `default_transport_mode_id` → nullable `default_transport_option_id` referencing the equivalent `transport_options` row |
| `destinations` | `destinations` (parent hierarchy, geographic metadata, source and verification fields retained) |
| `attractions` | `attractions` (retain place/coordinates/fees/scores, category, source and verification; retain `osm_type`, `osm_id`, `source_provider`, `data_source`, `osm_tags`, `last_synced_at`; add unique OSM identity key) |
| `attraction_categories`, `interest_tags` | `place_taxonomies`, distinguished by `taxonomy_type` |
| `attraction_tags` | `attraction_tags` (FK renamed to `taxonomy_id`; interest-type rows only) |
| `attraction_opening_hours`, `attraction_date_exceptions` | `attraction_schedules`: weekly day, open/close times, closure flag, notes; exception date, closure flag, times, reason, source URL, verified date |
| `transport_modes`, `transport_rates` | `transport_options`: mode name/code/description/status combined with each rate's destination scope, method, base/per-km/minimum fare, currency, effective dates, source notes, and active flag |
| `trips`, scalar fields from `trip_preferences` | `trips`: daily travel limits, indoor/outdoor preference, breaks, trekking preferences, walking/distance limits, acclimatization preference, scenic detours, and `preferred_transport_notes`; date/budget/type/status fields retained |
| `trip_interests`, `trip_attraction_preferences`, `trip_transport_modes` | `trip_selections`: taxonomy/tag ID, importance weight, preference level, attraction ID/type/notes, and transport option ID; unique target constraints prevent duplicates |
| `graph_nodes`, `graph_edges` | `attractions` and `travel_connections`: node name/type/coordinates/destination become curated attraction/hub records; edge endpoints become attraction IDs, with segment type, mode, distance, duration, cost/currency, direction, geometry, source, and active state preserved. A node not linked to an attraction is represented as a curated attraction or trip endpoint, not a second graph-node table. |
| `trekking_routes` | `trekking_routes` |
| `trekking_stages` | `travel_connections` rows with route ID/order, endpoints, distance, walking duration, elevation gain/loss, difficulty, overnight place, source and verification; `rest_notes` → `stage_notes`, `water_notes` retained. `geometry_json` intentionally deferred because detailed trail GIS/navigation is outside scope. |
| `itinerary_versions` | `itinerary_versions` (also receives algorithm metrics from `algorithm_runs`) |
| `algorithm_runs` | `itinerary_versions`: algorithm name, initial/final cost, elapsed time, swaps/iterations, status and aggregate metrics become typed columns; candidate raw/normalized scores live on `itinerary_stops`. Generic JSON inputs/outputs are decomposed rather than copied as opaque payloads. |
| `itinerary_days` | `itinerary_days`; date/order/type/time/notes retained. Existing `estimated_cost` is derived from related estimated `expenses`, avoiding a duplicate total. |
| `itinerary_stops` | `itinerary_stops`: attraction/stage target, stop order/type/title, planned times/duration, progress, optional/simulated flags, notes and score fields retained. `trekking_stage_id` → stage `travel_connections`; `transport_mode_id` → `transport_option_id` on its incoming connection; travel-from-previous minutes/distance and estimated cost are held once on the selected connection/expense, not duplicated on the stop. |
| `itinerary_route_segments` | `travel_connections`: from/to stop leg becomes the matching previous/current attraction endpoints; metrics, geometry, provider/profile, retrieval time retained; `route_status` → `routing_status`, notes → `route_notes`. Old `stale` state is derived from retrieval/verification age rather than mutating an immutable historical route row. |
| `visit_records`, `trip_disruptions` | `trip_events`: action/disruption type, start/end/duration, affected stop, reporter, timestamp, reported location, note/description and simulated flag retained. Current stop status/duration remains on `itinerary_stops`. |
| `expense_estimates`, `expense_records` | `expenses`: version/day/stop, category, description, quantity, unit/total amounts, currency, source/assumption, date and recorder retained; estimate and actual distinguished by `expense_type`. Legacy `transport` maps to `local_transport` or `intercity_transport` based on the record. |
| `saved_places` | `saved_places` |
| `occasion_events` | Removed from initial scope; optional verified occasions can be added later |
| `admin_activity_logs` | Removed from initial scope; not essential to trip planning or authentication |

Intentionally deferred: `trekking_stages.geometry_json` (full trail GIS), `occasion_events` (optional calendar enrichment), and `admin_activity_logs` (its action/entity audit stream is not needed for the initial trip-planning workflow). The separate `user_preferences` and `trip_preferences` row timestamps are not kept as independent history; changes update the owning `users.updated_at` or `trips.updated_at`. Other existing fields are retained, mapped to an existing relational field, or explicitly derived instead of stored twice.

The Laravel tables `migrations`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, and `failed_jobs` remain unchanged. The `migrations` repository is framework metadata, not one of the 17 application tables.

## 5. Required functionality coverage

| Feature | Schema support |
|---|---|
| Registration, login, admin/traveler roles | `users`; retain Laravel password-reset/session tables and role middleware |
| Profile and reusable defaults | Phone, currency, travel pace, indoor/outdoor preference on `users` |
| Hierarchical destinations | `destinations.parent_id` self-reference |
| City, intercity, hiking, trekking trips | `trips.trip_type`, destination/start/end, dates, timezone, budget, travelers, daily times, pace, and constraints |
| Multiple transport options | `transport_options` plus typed `trip_selections` rows |
| Attraction categories and interests | `place_taxonomies`, `attractions.category_id`, `attraction_tags` |
| Coordinates, visit length, fees, provenance | `attractions` source, verification, coordinates, duration, and fee columns |
| Weekly hours and exceptional closures | `attraction_schedules` with mutually exclusive weekly/exception scopes |
| Must/preferred/excluded places and weighted interests | Typed `trip_selections` rows with priority, weight, and level |
| Road routes and map display | OSRM previews/generation are dynamic; accepted legs are stored once in immutable `travel_connections` rows with endpoint snapshot, metrics, status, provider/profile, retrieval time, and only sourced geometry |
| Dijkstra | Attraction IDs are graph vertices; active `travel_connections` are directed/bidirectional weighted edges. Use one weight metric per run and reject negative weights. |
| SAW ranking | Trip weights/selections are relational; every candidate attraction has one `itinerary_stops` row with raw factor inputs, normalized factor scores, final suitability score, rank, and selected/excluded state. The seven weights, candidate count, and runtime are on `itinerary_versions`. Non-selected candidates remain queryable by version and rank for demonstrations and report calculations. |
| TSP with 2-opt | `itinerary_versions` stores initial/final route cost, cost metric, swap count, and runtime; ordered stops and incoming connection references preserve the result. |
| Day schedule and breaks | `itinerary_days` and typed `itinerary_stops` store date, order, local times, duration, meals, rest, transport, and overnight activities. |
| Version history and replanning | Immutable `itinerary_versions`; preserve previous versions, completed stops, and `trip_events`; activate a revision only after user confirmation. |
| Trekking | `trekking_routes` plus ordered `trek_stage` connection rows; no full GIS/trail-navigation schema. |
| Estimated vs actual costs | One `expenses` table with `expense_type`, category, currency, date, quantity, amount, and estimate source/assumption. |
| Occasions and admin audit | Excluded from the initial schema because they are supporting features, not essential to the requested core workflow. |

## 6. Important integrity and deletion rules

- Prefer deactivation (`is_active = false`) for destinations, attractions, categories, tags, transport options, routes, and connections once referenced.
- Cascade a user's owned trips and their dependent planning records when a user is explicitly deleted; do not cascade deletes from shared reference data into saved historical plans.
- Restrict deleting attractions/categories/tags/transport options that are referenced by trips or itinerary history; use deactivation instead.
- Cascade attraction schedules and tag-pivot rows when an attraction is permanently deleted.
- Cascade a trip's selections, versions, events, expenses, saved trip content, and trip-scoped custom route connections when the trip is explicitly deleted; connection references from itinerary rows are nullable for this cascade.
- Keep itinerary version rows and referenced connections immutable after creation. Create a new connection record when route-provider results change.
- Create/promote itinerary versions in a transaction; lock the trip while changing the active version. The generated unique `active_trip_id` also prevents multiple active versions per trip at the database level.
- Validate date order, mutually exclusive selection targets, taxonomy kind, event/version/trip consistency, and stop type/target consistency in Form Requests or services in addition to database constraints.
- Store trip-local times using `trips.timezone`; use `DATE` for travel days and `DATETIME` for visit/event timestamps.

## 7. Index and unique-constraint checklist

- `users.email` UNIQUE; `users.role`; `users.is_active`; FK/index on `default_transport_option_id`.
- `destinations.slug` UNIQUE; `destinations.parent_id`; (`destination_type`, `is_active`).
- `attractions` UNIQUE (`destination_id`, `slug`); (`destination_id`, `is_active`); (`place_type`, `is_active`); category and verification indexes.
- `place_taxonomies` UNIQUE (`taxonomy_type`, `name`), (`taxonomy_type`, `slug`), and (`id`, `taxonomy_type`); `attraction_tags` composite PK and reverse lookup index.
- `attraction_schedules` unique weekly-day and exception-date generated keys per attraction.
- `transport_options.option_code` UNIQUE; indexes by mode, destination, and active/effective scope.
- `trips` indexes (`user_id`, `status`, `start_date`), (`destination_id`, `status`), and `trip_type`.
- `trip_selections` unique trip-target pairs and (`trip_id`, `selection_type`).
- `travel_connections` unique (`trekking_route_id`, `stage_order`); indexes on active source/destination, trip scope, type, and transport option.
- `itinerary_versions` unique (`trip_id`, `version_number`), generated `active_trip_id`; (`trip_id`, `status`).
- `itinerary_days` unique (`itinerary_version_id`, `day_number`) and (`itinerary_version_id`, `itinerary_date`).
- `itinerary_stops` unique (`itinerary_day_id`, `stop_order`), (`itinerary_version_id`, `ranking_position`), and (`itinerary_version_id`, `attraction_id`); indexes on attraction, status, incoming connection, and (`itinerary_version_id`, `is_selected`).
- `trip_events` (`trip_id`, `occurred_at`) and (`itinerary_stop_id`, `event_type`).
- `expenses` (`trip_id`, `expense_type`, `expense_date`), (`itinerary_version_id`, `category`), and stop reference.
- `saved_places` composite PK (`user_id`, `attraction_id`) and reverse attraction lookup.

## 8. Algorithm evidence stored relationally

- **Weighted Scoring / SAW:** Save the selected interest weights on `trip_selections`; save the exact seven weights and named normalization method used on `itinerary_versions`; save each candidate's raw factor inputs, normalized factor scores, final suitability score, rank, and selection/exclusion reason on `itinerary_stops`. The final score is the sum of each normalized factor score multiplied by its version weight. Query by version and `ranking_position` to show the full candidate ranking, including attractions omitted from the final schedule. The calculation report can reproduce each weighted contribution from the stored factor scores and version weights without JSON or another table.
- **TSP with 2-opt:** Save the selected cost metric, initial route cost before optimization, final route cost, number of accepted (not merely attempted) swaps, and elapsed milliseconds in `initial_route_cost`, `final_route_cost`, `route_cost_metric`, `two_opt_swaps`, and `two_opt_duration_ms` on `itinerary_versions`. The final selected route order is stored in scheduled `itinerary_stops`; their incoming connection references provide the exact travel legs used.
- **Dijkstra:** Run on `travel_connections` with non-negative distance or duration weights; record aggregate call count and elapsed time on the version. Return no path when disconnected. Do not mix minutes and kilometers in one run.
- **Scheduling:** Persist scheduled arrival/departure and day assignments. Unschedulable attractions remain unscheduled with reasons in the version's feasibility summary.
- **Replanning:** Each accepted replan creates a new version; events retain the reported delay/closure/progress that caused it. Completed visits and earlier versions are not overwritten.

## 9. Database compatibility findings

The configured XAMPP server was queried read-only with `SELECT VERSION()` and reports **MariaDB 10.4.32**. Runtime read-only checks report InnoDB as the default engine, `check_constraint_checks = 1`, and `foreign_key_checks = 1`. No DDL or database changes were run.

| Feature | MariaDB 10.4.32 support | Design decision |
|---|---|---|
| CHECK constraints | Supported and enforced (MariaDB 10.2.1+); runtime `check_constraint_checks = 1`. Proposed predicates are valid row-level expressions. | Use CHECK for target exclusivity, taxonomy type markers, ranges, route-kind rules, coordinate pairs, expenses, and scoring snapshots. Use Laravel validation for field-level feedback and cross-row rules, not as a substitute for DB checks. |
| Composite foreign keys | Supported by InnoDB; runtime `foreign_key_checks = 1`. Referenced columns need a matching indexed key and compatible definitions. | `place_taxonomies(id,taxonomy_type)` has a UNIQUE key. Child discriminator columns use the same ENUM definition/collation. Nullable taxonomy targets are required only for interest rows by CHECK. |
| Generated columns | PERSISTENT/STORED generated columns are supported by InnoDB. | Use PERSISTENT generated scope keys for schedules and active-version uniqueness. |
| Indexes on generated columns | Supported for VIRTUAL and PERSISTENT generated columns. | Use PERSISTENT columns and index the generated values directly. |
| UNIQUE indexes on generated nullable columns | Supported; multiple NULLs are allowed in a MariaDB UNIQUE key. | Weekly/exception keys are unique within their active scope. `active_trip_id` is non-NULL only for an active version, allowing at most one active row per trip. |
| Proposed schedule keys | Supported as PERSISTENT generated TINYINT/DATE columns with UNIQUE indexes. | Keep one `attraction_schedules` table; no fallback table or application-only uniqueness is needed. |

These are version-based compatibility findings, checked against the installed MariaDB version and its documented InnoDB features; this task intentionally did not run CREATE/ALTER statements as a smoke test. See the [MariaDB generated columns documentation](https://mariadb.com/docs/server/reference/sql-statements/data-definition/create/generated-columns) and [MariaDB constraint documentation](https://mariadb.com/docs/server/reference/sql-statements/data-definition/constraint).

## 10. Proposed migration organization after approval

Keep the eight existing Laravel support tables and their config-compatible names. The framework's `migrations` table remains Laravel-managed. Replace the application migration sequence with a small, dependency-ordered set rather than a stream of add-column migrations:

1. Laravel support tables and `users`, including nullable `default_transport_option_id` but without its FK.
2. `destinations` and `place_taxonomies`.
3. `attractions`, `attraction_tags`, and `attraction_schedules`.
4. `transport_options`; after creating this table, add the FK from `users.default_transport_option_id`. Its rollback drops that FK before dropping `transport_options`; the nullable user column remains owned by the earlier `users` migration.
5. `trips` and `trip_selections`.
6. `trekking_routes` and `travel_connections`.
7. `itinerary_versions`, `itinerary_days`, and `itinerary_stops`.
8. `trip_events`, `expenses`, and `saved_places`.

Create each referenced parent/index before its child FK. For `trip_selections`, create `place_taxonomies` and its composite unique key first; create the selection table after trips, attractions, and transport options exist. Add nullable taxonomy target/discriminator columns and the composite FK during that table's creation. Use the same `ENUM('category','interest')` definition on both sides of each taxonomy composite FK.

## 11. Current-code impact (implementation deferred)

The current application has `User`, `Trip`, and `UserPreference` models; only user→trips, user→preferences, and trip→user relationships are defined. The profile controller writes `user_preferences`. Authentication expects a `users.password` column, and Laravel uses `password_reset_tokens`, `sessions`, database cache, and database queue tables. The proposal keeps Laravel's expected auth/support table names but moves default preference fields onto `users`, so the `User` model/profile controller must be updated after approval.

No trip-planning services or models for destinations, attractions, itineraries, expenses, routing, or trekking were found. Existing route/controller code currently covers authentication, profile, and dashboards only. Those features would require new models/services/controllers in Phase 3; this proposal does not claim that they already work.

## 12. Remaining known limitations and review gates

- A text-only address is retained but cannot be sent to OSRM until coordinates are supplied by a map pin or separately chosen geocoding flow; this proposal adds no geocoding service.
- OSRM may be unavailable or stale. An unavailable leg is explicitly marked and excluded from weighted routing; an estimated metric is clearly marked rather than represented as an OSRM result.
- Connection-to-stop order, connection trip ownership, and expense-to-trip/version ownership are cross-row invariants enforced by Laravel services; the DB FKs validate existence but cannot express all of these rules.
- Trekking stages retain endpoint, distance/time, elevation, difficulty, overnight, water/rest notes, and provenance; full trail geometry/navigation is intentionally deferred.
- The database feature compatibility is verified by version/runtime metadata and MariaDB documentation; no migration DDL was run in this proposal-only phase.

- Confirm the 17-application-table / 25-total-table target and the consolidation choices.
- Confirm use of one typed `trip_selections` table for interests, attraction priorities, and selected transport options.
- Confirm one `attraction_schedules` table with generated uniqueness keys.
- Confirm `travel_connections` serves both the curated Dijkstra graph and ordered trekking stages.
- Confirm occasions and admin activity logs are deferred.

## 13. Final core-requirements checklist

- [x] **25 physical tables:** 17 application tables plus the eight existing Laravel support tables; no new table is added.
- [x] **Users and preferences:** authentication, traveler/admin roles, profile fields, reusable currency/pace/indoor-outdoor settings, and default transport option.
- [x] **Trip planning and locations:** city/intercity/hiking/trekking trips, dates, budget, pace, travelers, constraints, linked attraction/hub endpoints, manually entered labels, map-pin coordinates, and OSRM-ready route snapshots.
- [x] **Attraction data:** hierarchical destinations, categories/interests, coordinates, fees, visit duration, source/OSM identity, verification, weekly hours, and date exceptions.
- [x] **Selection and routing:** relational must/preferred/excluded/interest/transport choices; SAW and TSP 2-opt evidence; Dijkstra edges; OSRM route status/metrics and Leaflet geometry where available.
- [x] **Itinerary and replanning:** immutable versions, daily schedules, scored candidates including non-selected attractions, ordered stops, progress/disruption events, and transaction-locked active-version promotion.
- [x] **Trekking and budget:** ordered stages and notes without GIS complexity; estimated and actual expenses with currencies and conditional integrity checks.
- [x] **No live tracking required:** no GPS tracking or dedicated location/GIS table is introduced.

**Stop point:** This revision changes only `database/final-schema-design.md`. No migrations, models, controllers, routes, or database objects were modified. Implementation waits for approval.
