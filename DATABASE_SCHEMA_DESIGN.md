# Database Schema Design: Smart Trip Planner

> **Proposal, not the current schema.** For what is implemented see [DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md#trip-and-itinerary-tables-as-implemented).

## 1. Database Design Overview

This design uses MariaDB 10.4.32 and Laravel 12 conventions. It follows the requirements in `design.md` without adding booking, payment, real-time location, or complete trail-GIS features.

The current project already has:

- Laravel's `users` table.
- `role` and `is_active` columns on `users`.
- `phone` and `preferred_currency` columns on `users`.
- `user_preferences`.
- A minimal `trips` table.

The proposed design extends these tables rather than recreating them. The existing `users.name` column should remain the student's implementation of the specification's `full_name` field. The existing `users.password` column should remain the Laravel implementation of the specification's password hash.

Money, coordinates, route weights, itinerary history, trekking stages, and progress updates are stored as structured relational data. Actual expenses are separated from estimated expenses. A generated itinerary is represented as a version, allowing replanning while preserving older plans and completed activities.

### Design principles

- Use `BIGINT UNSIGNED` primary keys and `foreignId()` in Laravel.
- Use `CHAR(3)` for ISO-style currency codes.
- Use `DECIMAL(10,7)` for coordinates.
- Use `DECIMAL(12,2)` for trip and currency totals.
- Use `enum` only for stable workflow values.
- Use junction tables for genuine many-to-many relationships.
- Use indexes for ownership, status, dates, route lookup, and itinerary ordering.
- Use soft deletes or `is_active` for reference data that may be historical.
- Use transactions when creating and activating itinerary versions.
- Never claim that an estimated route or cost is verified or guaranteed.

---

## 2. Functional Requirements Supported

This schema supports:

- Traveler and administrator accounts.
- Profile and default travel preferences.
- Destinations, attractions, categories, interest tags, and opening hours.
- Saved places.
- City, intercity, hiking, and trekking trips.
- Trip interests and must-visit or excluded attractions.
- Weighted Scoring-compatible attraction attributes.
- Graph nodes and weighted edges for Dijkstra.
- TSP-compatible attraction locations and travel costs.
- Curated trekking routes and ordered stages.
- Itinerary versions, days, ordered stops, and route segments.
- Manual progress and disruption reports.
- Planned estimates and actual expense records.
- Calendar occasions.
- Replanning without destroying earlier versions.
- Admin dataset management and activity reporting.

It deliberately does not support bookings, reservations, payments, live GPS tracking, or complete nationwide trail navigation.

---

## 3. Final Recommended Table List

### Required tables

| Table | Purpose |
|---|---|
| `users` | Existing Laravel authentication and account identity table |
| `password_reset_tokens` | Laravel password reset infrastructure |
| `sessions` | Laravel session infrastructure |
| `user_preferences` | Existing traveler default preferences |
| `destinations` | Hierarchical Nepal destinations and regions |
| `attraction_categories` | Main attraction categories |
| `interest_tags` | Interests used by attraction ranking |
| `attractions` | Attractions, stops, viewpoints, villages, and related places |
| `attraction_category` | Many-to-many category relationship |
| `attraction_tags` | Many-to-many attraction-interest relationship |
| `attraction_opening_hours` | Recurring weekly opening hours |
| `attraction_date_exceptions` | Holiday or date-specific closure exceptions |
| `transport_modes` | Bus, taxi, walking, and configured transport types |
| `transport_rates` | Configurable estimated transport cost assumptions |
| `graph_nodes` | Locations used as vertices by Dijkstra |
| `graph_edges` | Weighted connections used by Dijkstra |
| `trips` | Existing table, extended for complete trip planning |
| `trip_preferences` | Trip-specific constraints and trekking preferences |
| `trip_transport_modes` | Permitted transport modes for a trip |
| `trip_interests` | Selected interests and weights |
| `trip_attraction_preferences` | Must-visit, preferred, and excluded attractions |
| `itinerary_versions` | Original and revised itinerary history |
| `itinerary_days` | Day-by-day itinerary structure |
| `itinerary_stops` | Ordered visits and other schedule stops |
| `itinerary_route_segments` | Map and routing information between stops |
| `trekking_routes` | Limited curated trekking route definitions |
| `trekking_stages` | Ordered curated trekking stages |
| `visit_records` | Manual progress, delays, completions, and skips |
| `trip_disruptions` | Disruption reports that trigger replanning |
| `expense_estimates` | Generated or configured estimated expenses |
| `expense_records` | User-entered actual expenses |
| `saved_places` | Saved attractions |
| `occasion_events` | Verified or reviewed public holidays and local events |

### Optional but useful tables

| Table | Purpose | Classification |
|---|---|---|
| `algorithm_runs` | Store algorithm outputs and execution statistics for evaluation | Recommended |
| `admin_activity_logs` | Record administrator maintenance actions | Recommended |

### Tables not required

| Proposed entity | Decision |
|---|---|
| `route_connections` | Replaced by `graph_edges`; it would duplicate graph functionality |
| `itinerary_items` | Replaced by `itinerary_stops` |
| `progress_logs` | Replaced by `visit_records`, which distinguishes visit actions and timestamps |
| `trip_interests` | This is required and should be renamed to match the final design's junction-table naming |
| `trip_attractions` | Replaced by `trip_attraction_preferences`, which supports must-visit, preferred, and excluded states |
| `expense_categories` | Not required because enum categories are stable and no category-specific fields exist |
| Separate tables for each expense category | Not required; `expense_estimates` and `expense_records` avoid duplication |
| A separate calendar table | Not required; occasion events connect to dates, while trip and itinerary records provide the calendar |
| Full GIS/trail geometry tables | Not required; `geometry_json` is optional and only used for verified geometry |
| Booking, payment, reservation, or vendor tables | Excluded because they are outside `design.md` |

---

## 4. Detailed Table Specifications

### 4.1 Existing `users`

Laravel currently uses `name`, `email`, `password`, `email_verified_at`, and `remember_token`. Preserve these columns.

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | User identifier |
| `name` | `VARCHAR(120)` |  | No |  | Existing full-name field |
| `email` | `VARCHAR(190)` | Unique | No |  | Login email |
| `email_verified_at` | `TIMESTAMP` |  | Yes | `NULL` | Optional email verification time |
| `password` | `VARCHAR(255)` |  | No |  | Laravel hashed password |
| `remember_token` | `VARCHAR(100)` |  | Yes | `NULL` | Laravel remember-session token |
| `role` | `ENUM('traveler','admin')` | Index | No | `traveler` | Account role |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Prevents inactive accounts from using sessions |
| `phone` | `VARCHAR(30)` |  | Yes | `NULL` | Profile phone number |
| `preferred_currency` | `CHAR(3)` |  | No | `NPR` | Preferred currency |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Laravel timestamp |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Laravel timestamp |

Do not add a second user table or public signup role input.

### 4.2 `password_reset_tokens`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `email` | `VARCHAR(255)` | Primary | No |  | Account email |
| `token` | `VARCHAR(255)` |  | No |  | Password reset token |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Token creation time |

### 4.3 `sessions`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `VARCHAR(255)` | Primary | No |  | Laravel session identifier |
| `user_id` | `BIGINT UNSIGNED` | FK/index | Yes | `NULL` | Optional authenticated owner |
| `ip_address` | `VARCHAR(45)` |  | Yes | `NULL` | Session address |
| `user_agent` | `TEXT` |  | Yes | `NULL` | Browser user agent |
| `payload` | `LONGTEXT` |  | No |  | Serialized session |
| `last_activity` | `INT` | Index | No |  | Activity timestamp |

### 4.4 `user_preferences`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Preference row |
| `user_id` | `BIGINT UNSIGNED` | FK, unique | No |  | One preference row per user |
| `default_travel_pace` | `ENUM('relaxed','balanced','packed')` |  | No | `balanced` | Default pace |
| `default_currency` | `CHAR(3)` |  | No | `NPR` | Default currency |
| `indoor_outdoor_preference` | `ENUM('indoor','outdoor','mixed')` |  | Yes | `mixed` | Default setting |
| `default_transport_mode_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional design addition |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Deletion rule: `ON DELETE CASCADE`.

### 4.5 `destinations`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Destination |
| `parent_id` | `BIGINT UNSIGNED` | FK/self | Yes | `NULL` | Hierarchy such as district to locality |
| `name` | `VARCHAR(160)` |  | No |  | Display name |
| `slug` | `VARCHAR(180)` | Unique | No |  | URL slug |
| `destination_type` | `ENUM('country','province','district','city','region','locality')` | Index | No | `city` | Destination level |
| `country_code` | `CHAR(2)` |  | No | `NP` | Country code |
| `province` | `VARCHAR(100)` |  | Yes | `NULL` | Province name |
| `district` | `VARCHAR(100)` |  | Yes | `NULL` | District name |
| `description` | `TEXT` |  | Yes | `NULL` | Destination overview |
| `hero_image` | `VARCHAR(255)` |  | Yes | `NULL` | Local or configured image path |
| `latitude` | `DECIMAL(10,7)` |  | Yes | `NULL` | Map latitude |
| `longitude` | `DECIMAL(10,7)` |  | Yes | `NULL` | Map longitude |
| `best_season_notes` | `TEXT` |  | Yes | `NULL` | Seasonal planning note |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Verification source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source link |
| `last_verified_at` | `DATE` |  | Yes | `NULL` | Last verification |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active or archived |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Indexes: `(parent_id, is_active)`, `(destination_type, is_active)`, `(province, district)`.

### 4.6 `attraction_categories`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Category |
| `name` | `VARCHAR(100)` | Unique | No |  | Category name |
| `slug` | `VARCHAR(120)` | Unique | No |  | URL slug |
| `description` | `VARCHAR(500)` |  | Yes | `NULL` | Category description |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

### 4.7 `interest_tags`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Interest |
| `name` | `VARCHAR(100)` | Unique | No |  | Interest name |
| `slug` | `VARCHAR(120)` | Unique | No |  | URL slug |
| `description` | `VARCHAR(500)` |  | Yes | `NULL` | Interest description |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

### 4.8 `attractions`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Attraction or supported place |
| `destination_id` | `BIGINT UNSIGNED` | FK/index | No |  | Owning destination |
| `name` | `VARCHAR(180)` |  | No |  | Place name |
| `slug` | `VARCHAR(200)` | Unique | No |  | URL slug |
| `description` | `TEXT` |  | Yes | `NULL` | Place description |
| `place_type` | `ENUM('attraction','viewpoint','village','cultural_site','trailhead','rest_point','accommodation','transport_hub','food_area','other')` | Index | No | `attraction` | Supported location type |
| `latitude` | `DECIMAL(10,7)` | Index | Yes | `NULL` | Latitude |
| `longitude` | `DECIMAL(10,7)` | Index | Yes | `NULL` | Longitude |
| `estimated_visit_minutes` | `SMALLINT UNSIGNED` |  | Yes | `NULL` | Recommended visit duration |
| `entrance_fee` | `DECIMAL(10,2)` |  | Yes | `NULL` | Known entrance fee |
| `fee_currency` | `CHAR(3)` |  | No | `NPR` | Entrance fee currency |
| `quality_score` | `DECIMAL(5,2)` |  | Yes | `NULL` | Normalized quality input |
| `popularity_score` | `DECIMAL(5,2)` |  | Yes | `NULL` | Normalized popularity input |
| `indoor_outdoor` | `ENUM('indoor','outdoor','mixed','unknown')` | Index | No | `unknown` | Weighted Scoring characteristic |
| `difficulty_level` | `ENUM('easy','moderate','hard','unknown')` |  | No | `unknown` | Outdoor difficulty |
| `accessibility_notes` | `TEXT` |  | Yes | `NULL` | Access or accessibility information |
| `seasonal_notes` | `TEXT` |  | Yes | `NULL` | Seasonal limitations |
| `image_path` | `VARCHAR(255)` |  | Yes | `NULL` | Local image path |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Data source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source link |
| `last_verified_at` | `DATE` | Index | Yes | `NULL` | Verification date |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Soft deactivation |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Indexes: `(destination_id, is_active)`, `(destination_id, place_type)`, `(latitude, longitude)`.

### 4.9 `attraction_category`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `attraction_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Attraction |
| `category_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Category |

Composite primary key `(attraction_id, category_id)`. One attraction may belong to multiple categories.

### 4.10 `attraction_tags`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `attraction_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Attraction |
| `tag_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Interest tag |

Composite primary key `(attraction_id, tag_id)`.

### 4.11 `attraction_opening_hours`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Opening-hours record |
| `attraction_id` | `BIGINT UNSIGNED` | FK | No |  | Attraction |
| `day_of_week` | `TINYINT UNSIGNED` |  | No |  | 1–7, documented consistently |
| `opens_at` | `TIME` |  | Yes | `NULL` | Opening time |
| `closes_at` | `TIME` |  | Yes | `NULL` | Closing time |
| `is_closed` | `BOOLEAN` |  | No | `FALSE` | Closed all day |
| `notes` | `VARCHAR(255)` |  | Yes | `NULL` | Schedule note |

Unique constraint `(attraction_id, day_of_week)`.

### 4.12 `attraction_date_exceptions`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Exception |
| `attraction_id` | `BIGINT UNSIGNED` | FK | No |  | Attraction |
| `exception_date` | `DATE` |  | No |  | Exception date |
| `is_closed` | `BOOLEAN` |  | No | `FALSE` | Closed on this date |
| `opens_at` | `TIME` |  | Yes | `NULL` | Replacement opening |
| `closes_at` | `TIME` |  | Yes | `NULL` | Replacement closing |
| `reason` | `VARCHAR(255)` |  | Yes | `NULL` | Closure reason |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Verification source |
| `verified_at` | `DATE` |  | Yes | `NULL` | Verification date |

Unique constraint `(attraction_id, exception_date)`.

### 4.13 `transport_modes`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Transport mode |
| `name` | `VARCHAR(100)` | Unique | No |  | Display name |
| `mode_code` | `VARCHAR(50)` | Unique | No |  | Stable code |
| `description` | `VARCHAR(255)` |  | Yes | `NULL` | Description |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |

Examples are `walking`, `bus`, `taxi`, `private_vehicle`, and `ride_sharing`.

### 4.14 `transport_rates`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Rate |
| `transport_mode_id` | `BIGINT UNSIGNED` | FK | No |  | Mode |
| `destination_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional destination-specific rate |
| `rate_method` | `ENUM('fixed','per_km','base_plus_per_km','per_person')` |  | No | `fixed` | Calculation method |
| `base_fare` | `DECIMAL(10,2)` |  | No | `0.00` | Base fare |
| `rate_per_km` | `DECIMAL(10,2)` |  | No | `0.00` | Kilometer rate |
| `minimum_fare` | `DECIMAL(10,2)` |  | Yes | `NULL` | Minimum fare |
| `currency` | `CHAR(3)` |  | No | `NPR` | Rate currency |
| `effective_from` | `DATE` |  | Yes | `NULL` | Start date |
| `effective_to` | `DATE` |  | Yes | `NULL` | End date |
| `source_notes` | `TEXT` |  | Yes | `NULL` | Assumption source |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

### 4.15 `graph_nodes`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Graph vertex |
| `attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional attraction link |
| `destination_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional destination link |
| `node_name` | `VARCHAR(180)` |  | No |  | Vertex display name |
| `node_type` | `ENUM('attraction','transport_hub','trailhead','village','viewpoint','other')` | Index | No | `other` | Vertex type |
| `latitude` | `DECIMAL(10,7)` |  | Yes | `NULL` | Optional coordinate |
| `longitude` | `DECIMAL(10,7)` |  | Yes | `NULL` | Optional coordinate |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

### 4.16 `graph_edges`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Graph edge |
| `from_node_id` | `BIGINT UNSIGNED` | FK/index | No |  | Starting vertex |
| `to_node_id` | `BIGINT UNSIGNED` | FK/index | No |  | Ending vertex |
| `transport_mode_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional mode |
| `segment_type` | `ENUM('road_vehicle','urban_walk','trek_access','trek_stage','local_exploration')` | Index | No | `local_exploration` | Edge category |
| `distance_km` | `DECIMAL(10,3)` |  | Yes | `NULL` | Stored distance |
| `duration_minutes` | `DECIMAL(10,2)` |  | Yes | `NULL` | Stored duration |
| `estimated_cost` | `DECIMAL(10,2)` |  | Yes | `NULL` | Estimated cost |
| `currency` | `CHAR(3)` |  | No | `NPR` | Cost currency |
| `is_bidirectional` | `BOOLEAN` |  | No | `TRUE` | Whether reverse travel is valid |
| `geometry_json` | `LONGTEXT` |  | Yes | `NULL` | Verified geometry only |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source URL |
| `last_verified_at` | `DATE` |  | Yes | `NULL` | Verification date |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Index `(from_node_id, to_node_id, is_active)`. Graph edge weights must be non-negative.

### 4.17 `trips`

The existing table must be extended rather than recreated.

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Trip |
| `user_id` | `BIGINT UNSIGNED` | FK/index | No |  | Trip owner |
| `title` | `VARCHAR(180)` |  | No |  | Trip title |
| `trip_type` | `ENUM('city','intercity','hiking','trekking')` | Index | No | `city` | Trip type |
| `destination_id` | `BIGINT UNSIGNED` | FK/index | Yes | `NULL` | Selected destination |
| `start_location_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Linked start attraction/place |
| `start_location_text` | `VARCHAR(180)` |  | Yes | `NULL` | Free-text fallback |
| `end_location_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Linked end place |
| `start_date` | `DATE` | Index | No |  | First date |
| `end_date` | `DATE` | Index | No |  | Final date |
| `daily_start_time` | `TIME` |  | No | `08:00:00` | Usable start time |
| `daily_end_time` | `TIME` |  | No | `18:00:00` | Usable end time |
| `traveler_count` | `SMALLINT UNSIGNED` |  | No | `1` | Number of travelers |
| `budget_amount` | `DECIMAL(12,2)` |  | Yes | `NULL` | Trip budget |
| `budget_currency` | `CHAR(3)` |  | No | `NPR` | Budget currency |
| `budget_flexibility` | `ENUM('strict','flexible')` |  | No | `flexible` | Budget behavior |
| `travel_pace` | `ENUM('relaxed','balanced','packed')` |  | No | `balanced` | Trip pace |
| `status` | `ENUM('draft','planned','ongoing','completed','cancelled')` | Index | No | `draft` | Planning lifecycle |
| `notes` | `TEXT` |  | Yes | `NULL` | Traveler notes |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |
| `deleted_at` | `TIMESTAMP` |  | Yes | `NULL` | Soft delete |

Indexes: `(user_id, status, start_date)`, `(destination_id, status)`, `(trip_type, status)`.

### 4.18 `trip_preferences`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Trip preference |
| `trip_id` | `BIGINT UNSIGNED` | FK, unique | No |  | One row per trip |
| `max_daily_travel_minutes` | `SMALLINT UNSIGNED` |  | Yes | `NULL` | Maximum travel |
| `indoor_outdoor_preference` | `ENUM('indoor','outdoor','mixed')` |  | No | `mixed` | Preference |
| `max_travel_between_stops_minutes` | `SMALLINT UNSIGNED` |  | Yes | `NULL` | Leg limit |
| `include_meal_breaks` | `BOOLEAN` |  | No | `TRUE` | Reserve meal time |
| `include_rest_breaks` | `BOOLEAN` |  | No | `TRUE` | Reserve rest time |
| `preferred_transport_notes` | `VARCHAR(500)` |  | Yes | `NULL` | Additional transport preference |
| `trekking_experience` | `ENUM('beginner','intermediate','experienced')` |  | Yes | `NULL` | Trekking experience |
| `trekking_difficulty` | `ENUM('easy','moderate','hard')` |  | Yes | `NULL` | Preferred difficulty |
| `max_walking_hours_per_day` | `DECIMAL(4,2)` |  | Yes | `NULL` | Daily walking limit |
| `max_daily_distance_km` | `DECIMAL(6,2)` |  | Yes | `NULL` | Daily distance limit |
| `rest_acclimatization_preference` | `VARCHAR(100)` |  | Yes | `NULL` | Rest preference |
| `scenic_detours` | `BOOLEAN` |  | No | `FALSE` | Allow scenic detours |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

### 4.19 `trip_transport_modes`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `trip_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Trip |
| `transport_mode_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Allowed transport mode |

Composite primary key `(trip_id, transport_mode_id)`.

### 4.20 `trip_interests`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `trip_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Trip |
| `tag_id` | `BIGINT UNSIGNED` | PK/FK | No |  | Interest |
| `importance_weight` | `DECIMAL(6,4)` |  | Yes | `NULL` | Weighted Scoring input |
| `preference_level` | `ENUM('low','medium','high')` |  | Yes | `NULL` | Human-readable priority |

Composite primary key `(trip_id, tag_id)`.

### 4.21 `trip_attraction_preferences`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Preference row |
| `trip_id` | `BIGINT UNSIGNED` | FK/index | No |  | Trip |
| `attraction_id` | `BIGINT UNSIGNED` | FK/index | No |  | Attraction |
| `preference_type` | `ENUM('must_visit','preferred','excluded')` |  | No | `preferred` | Constraint |
| `notes` | `VARCHAR(255)` |  | Yes | `NULL` | Optional traveler note |

Unique `(trip_id, attraction_id)`.

### 4.22 `itinerary_versions`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Version |
| `trip_id` | `BIGINT UNSIGNED` | FK/index | No |  | Owning trip |
| `version_number` | `INT UNSIGNED` |  | No |  | Sequential version |
| `version_reason` | `ENUM('initial','manual_edit','replan','regenerated','demo')` |  | No | `initial` | Why it was created |
| `status` | `ENUM('draft','active','superseded')` | Index | No | `draft` | Version state |
| `total_estimated_cost` | `DECIMAL(12,2)` |  | Yes | `NULL` | Planned total |
| `currency` | `CHAR(3)` |  | No | `NPR` | Cost currency |
| `total_travel_minutes` | `INT UNSIGNED` |  | Yes | `NULL` | Estimated travel |
| `total_distance_km` | `DECIMAL(10,2)` |  | Yes | `NULL` | Estimated distance |
| `algorithm_summary_json` | `JSON` |  | Yes | `NULL` | Limited non-sensitive summary |
| `feasibility_summary` | `TEXT` |  | Yes | `NULL` | Warnings and explanation |
| `created_by_user_id` | `BIGINT UNSIGNED` | FK | No |  | Creator |
| `created_at` | `TIMESTAMP` |  | No |  | Creation time |

Unique `(trip_id, version_number)`. Only one active version per trip should be enforced transactionally.

### 4.23 `itinerary_days`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Day |
| `itinerary_version_id` | `BIGINT UNSIGNED` | FK/index | No |  | Parent version |
| `day_number` | `SMALLINT UNSIGNED` |  | No |  | Sequential day |
| `itinerary_date` | `DATE` | Index | No |  | Calendar date |
| `day_type` | `ENUM('travel','sightseeing','rest','trek_stage','mixed')` |  | No | `mixed` | Day category |
| `title` | `VARCHAR(180)` |  | Yes | `NULL` | Day title |
| `start_time` | `TIME` |  | Yes | `NULL` | Day start |
| `end_time` | `TIME` |  | Yes | `NULL` | Day end |
| `estimated_cost` | `DECIMAL(10,2)` |  | Yes | `NULL` | Day estimate |
| `notes` | `TEXT` |  | Yes | `NULL` | Day note |

Unique `(itinerary_version_id, day_number)`. Index `(itinerary_version_id, itinerary_date)`.

### 4.24 `itinerary_stops`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Stop |
| `itinerary_day_id` | `BIGINT UNSIGNED` | FK/index | No |  | Parent day |
| `attraction_id` | `BIGINT UNSIGNED` | FK/index | Yes | `NULL` | Linked attraction |
| `trekking_stage_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Linked curated stage |
| `stop_order` | `SMALLINT UNSIGNED` |  | No |  | Ordered position |
| `stop_type` | `ENUM('attraction','meal','rest','transport','overnight','trek_stage','custom')` |  | No | `attraction` | Stop category |
| `title_override` | `VARCHAR(180)` |  | Yes | `NULL` | Optional title |
| `planned_arrival` | `DATETIME` |  | Yes | `NULL` | Planned arrival |
| `planned_departure` | `DATETIME` |  | Yes | `NULL` | Planned departure |
| `visit_duration_minutes` | `SMALLINT UNSIGNED` |  | Yes | `NULL` | Scheduled visit |
| `travel_from_previous_minutes` | `DECIMAL(8,2)` |  | Yes | `NULL` | Leg duration |
| `travel_distance_from_previous_km` | `DECIMAL(10,3)` |  | Yes | `NULL` | Leg distance |
| `transport_mode_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Used mode |
| `estimated_cost` | `DECIMAL(10,2)` |  | Yes | `NULL` | Stop estimate |
| `status` | `ENUM('planned','in_progress','completed','skipped','unavailable')` | Index | No | `planned` | Stop progress |
| `is_optional` | `BOOLEAN` |  | No | `FALSE` | Optional stop |
| `notes` | `TEXT` |  | Yes | `NULL` | Stop notes |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Unique `(itinerary_day_id, stop_order)`. A custom stop may omit both references.

### 4.25 `itinerary_route_segments`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Segment |
| `itinerary_version_id` | `BIGINT UNSIGNED` | FK/index | No |  | Owning version |
| `from_stop_id` | `BIGINT UNSIGNED` | FK | No |  | From stop |
| `to_stop_id` | `BIGINT UNSIGNED` | FK | No |  | To stop |
| `segment_type` | `ENUM('road_vehicle','urban_walk','trek_access','trek_stage','local_exploration')` |  | No | `local_exploration` | Segment type |
| `distance_km` | `DECIMAL(10,3)` |  | Yes | `NULL` | Estimated or stored distance |
| `duration_minutes` | `DECIMAL(8,2)` |  | Yes | `NULL` | Estimated duration |
| `estimated_cost` | `DECIMAL(10,2)` |  | Yes | `NULL` | Estimated cost |
| `geometry_json` | `LONGTEXT` |  | Yes | `NULL` | Verified route geometry only |
| `routing_provider` | `VARCHAR(100)` |  | Yes | `NULL` | OSRM or curated provider |
| `routing_profile` | `VARCHAR(100)` |  | Yes | `NULL` | Routing profile |
| `retrieved_at` | `DATETIME` |  | Yes | `NULL` | Retrieval time |
| `route_status` | `ENUM('available','estimated','unavailable','stale')` |  | No | `estimated` | Data status |
| `notes` | `VARCHAR(500)` |  | Yes | `NULL` | Limitations |

### 4.26 `trekking_routes`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Trek route |
| `destination_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Related destination |
| `name` | `VARCHAR(180)` |  | No |  | Route name |
| `slug` | `VARCHAR(200)` | Unique | No |  | URL slug |
| `description` | `TEXT` |  | Yes | `NULL` | Route summary |
| `start_attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Start place |
| `end_attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | End place |
| `difficulty` | `ENUM('easy','moderate','hard','unknown')` |  | No | `unknown` | Route difficulty |
| `typical_days` | `SMALLINT UNSIGNED` |  | Yes | `NULL` | Typical duration |
| `season_notes` | `TEXT` |  | Yes | `NULL` | Verified seasonal notes |
| `permit_notes` | `TEXT` |  | Yes | `NULL` | Permit information |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source link |
| `last_verified_at` | `DATE` |  | Yes | `NULL` | Verification date |
| `is_active` | `BOOLEAN` | Index | No | `TRUE` | Active status |

### 4.27 `trekking_stages`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Stage |
| `trekking_route_id` | `BIGINT UNSIGNED` | FK/index | No |  | Parent route |
| `stage_order` | `SMALLINT UNSIGNED` |  | No |  | Ordered stage |
| `from_attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Start place |
| `to_attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | End place |
| `overnight_attraction_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Overnight location |
| `distance_km` | `DECIMAL(8,2)` |  | Yes | `NULL` | Curated stage distance |
| `walking_duration_minutes` | `INT UNSIGNED` |  | Yes | `NULL` | Curated duration |
| `elevation_gain_m` | `INT` |  | Yes | `NULL` | Elevation gain |
| `elevation_loss_m` | `INT` |  | Yes | `NULL` | Elevation loss |
| `difficulty` | `ENUM('easy','moderate','hard','unknown')` |  | No | `unknown` | Stage difficulty |
| `rest_notes` | `TEXT` |  | Yes | `NULL` | Rest information |
| `water_notes` | `TEXT` |  | Yes | `NULL` | Water information |
| `geometry_json` | `LONGTEXT` |  | Yes | `NULL` | Reliable geometry only |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source link |
| `last_verified_at` | `DATE` |  | Yes | `NULL` | Verification date |

Unique `(trekking_route_id, stage_order)`.

### 4.28 `visit_records`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Progress record |
| `itinerary_stop_id` | `BIGINT UNSIGNED` | FK/index | No |  | Updated stop |
| `user_id` | `BIGINT UNSIGNED` | FK | No |  | Reporting traveler |
| `action_type` | `ENUM('started','completed','skipped','location_updated','time_corrected')` | Index | No | `location_updated` | Manual action |
| `actual_start_at` | `DATETIME` |  | Yes | `NULL` | Actual start |
| `actual_end_at` | `DATETIME` |  | Yes | `NULL` | Actual end |
| `actual_duration_minutes` | `INT UNSIGNED` |  | Yes | `NULL` | Actual duration |
| `reported_location_at_action` | `VARCHAR(180)` |  | Yes | `NULL` | User-reported location text |
| `user_note` | `TEXT` |  | Yes | `NULL` | Traveler note |
| `is_simulated` | `BOOLEAN` |  | No | `FALSE` | Demo/simulation flag |
| `created_at` | `TIMESTAMP` |  | No |  | Event time |

### 4.29 `trip_disruptions`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Disruption |
| `trip_id` | `BIGINT UNSIGNED` | FK/index | No |  | Trip |
| `itinerary_version_id` | `BIGINT UNSIGNED` | FK/index | No |  | Affected version |
| `reported_by_user_id` | `BIGINT UNSIGNED` | FK | No |  | Reporter |
| `disruption_type` | `ENUM('delay','extra_visit_time','closure','skip','weather_concern','transport_issue','other')` | Index | No | `other` | Disruption category |
| `affected_stop_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional stop |
| `delay_minutes` | `INT UNSIGNED` |  | Yes | `NULL` | Additional delay |
| `reported_at` | `DATETIME` |  | No |  | Report time |
| `reported_location_text` | `VARCHAR(180)` |  | Yes | `NULL` | User-reported location |
| `description` | `TEXT` |  | Yes | `NULL` | Additional details |
| `is_simulated` | `BOOLEAN` |  | No | `FALSE` | Demo/simulation flag |

### 4.30 `expense_estimates`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Estimate |
| `itinerary_version_id` | `BIGINT UNSIGNED` | FK/index | No |  | Owning plan |
| `itinerary_day_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional day |
| `category` | `ENUM('intercity_transport','local_transport','entrance_fee','activity','food','accommodation','permit','guide','miscellaneous')` | Index | No | `miscellaneous` | Expense category |
| `description` | `VARCHAR(255)` |  | Yes | `NULL` | Estimate description |
| `quantity` | `DECIMAL(10,2)` |  | No | `1.00` | Quantity |
| `unit_cost` | `DECIMAL(10,2)` |  | No |  | One-unit estimate |
| `total_cost` | `DECIMAL(12,2)` |  | No |  | Calculated estimate |
| `currency` | `CHAR(3)` |  | No | `NPR` | Currency |
| `estimate_source` | `VARCHAR(180)` |  | Yes | `NULL` | Source or assumption label |
| `is_assumption` | `BOOLEAN` |  | No | `FALSE` | Whether value is assumed |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |

### 4.31 `expense_records`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Actual expense |
| `trip_id` | `BIGINT UNSIGNED` | FK/index | No |  | Trip |
| `user_id` | `BIGINT UNSIGNED` | FK | No |  | Recorder |
| `itinerary_stop_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional related stop |
| `expense_date` | `DATE` | Index | No |  | Expense date |
| `category` | `ENUM('transport','food','accommodation','entrance_fee','activity','permit','guide','miscellaneous')` | Index | No | `miscellaneous` | Expense category |
| `description` | `VARCHAR(255)` |  | Yes | `NULL` | Expense description |
| `amount` | `DECIMAL(12,2)` |  | No |  | Actual amount |
| `currency` | `CHAR(3)` |  | No | `NPR` | Currency |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Index `(trip_id, expense_date)`.

### 4.32 `saved_places`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Saved record |
| `user_id` | `BIGINT UNSIGNED` | FK/index | No |  | User |
| `attraction_id` | `BIGINT UNSIGNED` | FK/index | No |  | Attraction |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Saved time |

Unique `(user_id, attraction_id)`. Deletion: cascade.

### 4.33 `occasion_events`

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Occasion |
| `destination_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional destination scope |
| `name` | `VARCHAR(180)` |  | No |  | Occasion name |
| `event_type` | `ENUM('public_holiday','festival','local_event','seasonal_event','personal_reminder')` | Index | No | `local_event` | Occasion type |
| `start_date` | `DATE` | Index | No |  | First date |
| `end_date` | `DATE` | Index | No |  | Final date |
| `description` | `TEXT` |  | Yes | `NULL` | Occasion description |
| `source_name` | `VARCHAR(180)` |  | Yes | `NULL` | Source |
| `source_url` | `VARCHAR(500)` |  | Yes | `NULL` | Source link |
| `last_verified_at` | `DATE` |  | Yes | `NULL` | Verification date |
| `confidence_status` | `ENUM('verified','needs_review','unverified')` |  | No | `needs_review` | Data confidence |
| `is_visible` | `BOOLEAN` | Index | No | `TRUE` | Calendar visibility |
| `created_by_user_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Admin creator |
| `created_at` | `TIMESTAMP` |  | Yes | `NULL` | Creation time |
| `updated_at` | `TIMESTAMP` |  | Yes | `NULL` | Update time |

Index `(start_date, end_date, destination_id)`.

### 4.34 `algorithm_runs` — optional

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Run |
| `trip_id` | `BIGINT UNSIGNED` | FK | No |  | Evaluated trip |
| `itinerary_version_id` | `BIGINT UNSIGNED` | FK | Yes | `NULL` | Optional result |
| `algorithm_name` | `ENUM('weighted_scoring','tsp_2opt','dijkstra','scheduler','replanning')` | Index | No | `scheduler` | Algorithm |
| `input_summary_json` | `JSON` |  | Yes | `NULL` | Non-sensitive summary |
| `output_summary_json` | `JSON` |  | Yes | `NULL` | Non-sensitive summary |
| `initial_cost` | `DECIMAL(12,3)` |  | Yes | `NULL` | Starting metric |
| `final_cost` | `DECIMAL(12,3)` |  | Yes | `NULL` | Final metric |
| `execution_time_ms` | `INT UNSIGNED` |  | Yes | `NULL` | Runtime |
| `iterations_or_swaps` | `INT UNSIGNED` |  | Yes | `NULL` | Iteration count |
| `status` | `ENUM('success','failed','partial')` |  | No | `success` | Execution status |
| `created_at` | `TIMESTAMP` |  | No |  | Run time |

### 4.35 `admin_activity_logs` — optional

| Column | Data type | Key | Null | Default | Description |
|---|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK | No | Auto increment | Log |
| `admin_user_id` | `BIGINT UNSIGNED` | FK | No |  | Administrator |
| `action` | `VARCHAR(100)` | Index | No |  | Action name |
| `entity_type` | `VARCHAR(100)` |  | No |  | Managed entity |
| `entity_id` | `BIGINT UNSIGNED` |  | Yes | `NULL` | Managed entity ID |
| `description` | `TEXT` |  | Yes | `NULL` | Audit description |
| `created_at` | `TIMESTAMP` |  | No |  | Action time |

---

## 5. Relationships

- `users` 1 → M `trips`.
- `users` 1 → 1 `user_preferences`.
- `users` M → M `attractions` through `saved_places`.
- `users` M → M `trips`? No; only trips are owned directly by users.
- `destinations` 1 → M `destinations` through `parent_id`.
- `destinations` 1 → M `attractions`.
- `destinations` 1 → M `trips`.
- `destinations` 1 → M `occasion_events`.
- `attractions` M → M `attraction_categories` through `attraction_category`.
- `attractions` M → M `interest_tags` through `attraction_tags`.
- `attractions` 1 → M `attraction_opening_hours`.
- `attractions` 1 → M `attraction_date_exceptions`.
- `attractions` 1 → M `saved_places`.
- `transport_modes` 1 → M `transport_rates`.
- `transport_modes` M → M `trips` through `trip_transport_modes`.
- `graph_nodes` M → M `graph_nodes` through `graph_edges`.
- `graph_nodes` may link to one destination or attraction.
- `trips` 1 → 1 `trip_preferences`.
- `trips` M → M `interest_tags` through `trip_interests`.
- `trips` M → M `attractions` through `trip_attraction_preferences`.
- `trips` 1 → M `itinerary_versions`.
- `trips` 1 → M `trip_disruptions`.
- `trips` 1 → M `expense_records`.
- `itinerary_versions` 1 → M `itinerary_days`.
- `itinerary_versions` 1 → M `itinerary_route_segments`.
- `itinerary_versions` 1 → M `expense_estimates`.
- `itinerary_days` 1 → M `itinerary_stops`.
- `itinerary_stops` may belong to one attraction or one trekking stage.
- `itinerary_stops` 1 → M `visit_records`.
- `itinerary_stops` 1 → M `expense_records`.
- `trekking_routes` 1 → M `trekking_stages`.
- `trekking_stages` may link from, to, and overnight attractions.
- `trip_disruptions` may reference an affected itinerary stop.

---

## 6. Mermaid ER Diagram

```mermaid
erDiagram
    users ||--o{ trips : owns
    users ||--o| user_preferences : has
    users ||--o{ saved_places : saves
    users ||--o{ expense_records : records
    users ||--o{ visit_records : reports
    users ||--o{ trip_disruptions : reports

    destinations ||--o{ destinations : contains
    destinations ||--o{ attractions : contains
    destinations ||--o{ trips : selected_for
    destinations ||--o{ occasion_events : scopes
    destinations ||--o{ trekking_routes : hosts

    attraction_categories ||--o{ attraction_category : classifies
    interest_tags ||--o{ attraction_tags : characterizes
    interest_tags ||--o{ trip_interests : selected_by
    attractions ||--o{ attraction_category : classified_as
    attractions ||--o{ attraction_tags : tagged_as
    attractions ||--o{ attraction_opening_hours : has
    attractions ||--o{ attraction_date_exceptions : has
    attractions ||--o{ saved_places : saved_as
    attractions ||--o{ trip_attraction_preferences : constrained_by

    transport_modes ||--o{ transport_rates : has
    transport_modes ||--o{ trip_transport_modes : allowed_for
    trips ||--o{ trip_transport_modes : allows
    trips ||--o| trip_preferences : has
    trips ||--o{ trip_interests : selects
    trips ||--o{ trip_attraction_preferences : constrains

    graph_nodes ||--o{ graph_edges : from
    graph_nodes ||--o{ graph_edges : to
    graph_nodes o|--o| attractions : represents
    graph_nodes o|--o| destinations : represents

    trips ||--o{ itinerary_versions : generates
    itinerary_versions ||--o{ itinerary_days : contains
    itinerary_versions ||--o{ itinerary_route_segments : contains
    itinerary_versions ||--o{ expense_estimates : estimates
    itinerary_versions ||--o{ algorithm_runs : evaluates
    itinerary_days ||--o{ itinerary_stops : schedules
    itinerary_stops o|--o| attractions : references
    itinerary_stops o|--o| trekking_stages : references
    itinerary_stops ||--o{ visit_records : tracks
    itinerary_stops ||--o{ expense_records : relates_to

    trekking_routes ||--o{ trekking_stages : contains
    trips ||--o{ trip_disruptions : experiences
    trip_disruptions o|--o| itinerary_stops : affects
```

---

## 7. Important Design Decisions

1. **Extend existing tables, do not duplicate users or trips.**
   The live project already has `users`, `trips`, `user_preferences`, and password/session infrastructure. Implementation should add missing trip fields rather than create parallel tables.

2. **Use `name` instead of renaming it to `full_name`.**
   Renaming a live Laravel column would add migration risk without improving functionality.

3. **Separate estimated and actual expenses.**
   `expense_estimates` belongs to an itinerary version, while `expense_records` belongs to a trip and optional stop. This prevents assumptions from being mistaken for payments.

4. **Use itinerary versions as immutable plans.**
   Each generation or replan creates a new version. Completed activities are preserved through visit records. Old plans remain available for comparison.

5. **Use `itinerary_stops` as the central scheduling table.**
   It stores attraction visits, rest, meal, transport, overnight, trekking, and custom stops without creating one table per stop type.

6. **Use `trip_attraction_preferences` instead of separate must-visit or excluded tables.**
   It is one small pivot-like entity with a preference type.

7. **Keep interest tags separate from categories.**
   Categories describe the management taxonomy. Tags express traveler interests and Weighted Scoring characteristics.

8. **Keep `graph_nodes` and `graph_edges` as the application-owned graph.**
   This supports Dijkstra and trekking/city route calculations without reproducing a complete GIS database.

9. **Do not store OSRM's complete map database.**
   OSRM can be called for supported road segments. Store only an obtained route segment, provider, profile, status, and optional verified geometry.

10. **Do not store straight lines as trekking trails.**
    Curated stage geometry is optional and should contain only reliable geometry. A missing geometry value is safer than fabricated trail information.

11. **Only one active itinerary version per trip.**
    A database constraint alone cannot enforce this cleanly in MariaDB, so application transactions plus indexing should enforce it.

12. **Use soft deletion for trips and `is_active` for reference data.**
    This protects old itinerary references and administrator-managed historical data.

13. **Store one currency code per amount.**
    This allows future currency conversion support but does not silently convert or imply real-time exchange rates.

14. **Occasions are useful and are not redundant.**
    They represent independent calendar events that can exist outside an itinerary.

15. **No payment or booking fields are included.**
    This keeps the schema consistent with the application's explicit scope.

---

## 8. Mapping to Project Algorithms

### Weighted Scoring / Simple Additive Weighting

Required inputs:

- `attractions.quality_score`
- `attractions.popularity_score`
- `attractions.indoor_outdoor`
- `attractions.difficulty_level`
- `attractions.estimated_visit_minutes`
- `attraction_tags`
- `trip_interests`
- `trip_attraction_preferences`
- `trip_preferences`
- `attraction_opening_hours`
- `attraction_date_exceptions`

The algorithm must not store a separate permanent attraction score for every trip. Scores are trip-specific calculation results. Recommended reasons can be derived by the service and optionally summarized in `itinerary_versions.algorithm_summary_json`.

### TSP with 2-opt

Required inputs:

- `trip_attraction_preferences` for candidate attractions.
- `attractions.latitude` and `attractions.longitude`.
- `graph_edges.distance_km` or `duration_minutes`.
- `itinerary_route_segments` for route estimates.
- `itinerary_stops` for the resulting ordered sequence.

The TSP cost matrix is calculated at runtime. It should not be duplicated as a permanent table.

### Dijkstra

Required inputs:

- `graph_nodes`.
- `graph_edges.from_node_id`.
- `graph_edges.to_node_id`.
- `graph_edges.distance_km`.
- `graph_edges.duration_minutes`.
- `graph_edges.estimated_cost`.
- `graph_edges.is_bidirectional`.
- `graph_edges.transport_mode_id`.
- `graph_edges.segment_type`.
- `graph_edges.is_active`.

Negative edge weights must be rejected. Dijkstra results are normally transient and do not belong in a separate algorithm table. `itinerary_route_segments` stores the final route segment presented to the traveler.

### Scheduler

The scheduler reads the trip dates and availability, opening hours, visit durations, route segments, trekking stages, and disruption updates. The output is written to `itinerary_days`, `itinerary_stops`, and `expense_estimates`.

### Dynamic Replanning

Replanning reads:

- `visit_records`.
- `trip_disruptions`.
- The latest active `itinerary_versions` row.
- Existing completed itinerary stops.
- Opening hours and exceptions.
- Remaining candidate attractions.
- Route data.

The result is a new itinerary version. Completed stops remain completed and are not silently removed or reset.

---

## 9. Recommended Migration Creation Order

Existing migrations must not be modified or deleted. A future implementation should add only the missing migrations in a dependency-safe order:

1. User preference additions to `users` and `user_preferences`, if not already applied.
2. Extend `trips` with destination, locations, availability, budget flexibility, and notes.
3. Create `destinations`.
4. Create `attraction_categories`.
5. Create `interest_tags`.
6. Create `attractions`.
7. Create `attraction_category`.
8. Create `attraction_tags`.
9. Create `attraction_opening_hours`.
10. Create `attraction_date_exceptions`.
11. Create `transport_modes`.
12. Create `transport_rates`.
13. Create `graph_nodes`.
14. Create `graph_edges`.
15. Create `trip_preferences`.
16. Create `trip_transport_modes`.
17. Create `trip_interests`.
18. Create `trip_attraction_preferences`.
19. Create `trekking_routes`.
20. Create `trekking_stages`.
21. Create `itinerary_versions`.
22. Create `itinerary_days`.
23. Create `itinerary_stops`.
24. Create `itinerary_route_segments`.
25. Create `visit_records`.
26. Create `trip_disruptions`.
27. Create `expense_estimates`.
28. Create `expense_records`.
29. Create `saved_places`.
30. Create `occasion_events`.
31. Optionally create `algorithm_runs`.
32. Optionally create `admin_activity_logs`.

Any implementation migration should add foreign keys after the referenced tables exist and use transactions for itinerary version activation.

---

## 10. Sample Records for Development and Testing

### Destinations

| Name | Type | Province/District | Example purpose |
|---|---|---|---|
| Kathmandu Valley | region | Bagmati / Kathmandu Valley | City and heritage travel |
| Kathmandu | city | Bagmati / Kathmandu | General city planning |
| Patan | locality | Bagmati / Lalitpur | Heritage example |
| Bhaktapur | locality | Bagmati / Bhaktapur | Heritage example |
| Pokhara | city | Gandaki / Kaski | Lakeside and outdoor travel |

Use only verified descriptions and coordinates. Do not fabricate opening hours or fees.

### Interest tags

- culture
- heritage
- nature
- adventure
- food
- sightseeing
- photography

### Attraction categories

- heritage
- religious
- viewpoint
- museum
- park
- village
- trailhead
- accommodation
- transport_hub

### Transport modes

- walking
- bus
- taxi
- private_vehicle
- ride_sharing

### Example user

```text
name: Test Traveler
email: traveler@example.test
role: traveler
is_active: true
preferred_currency: NPR
default_travel_pace: balanced
default_currency: NPR
indoor_outdoor_preference: mixed
```

### Example trip

```text
title: Kathmandu Valley Heritage Weekend
trip_type: city
destination: Kathmandu Valley
start_location_text: Kathmandu
start_date: 2027-03-12
end_date: 2027-03-14
daily_start_time: 08:00
daily_end_time: 18:00
travel_pace: balanced
budget_amount: 15000.00
budget_currency: NPR
status: draft
```

Example interests:

- culture: high
- heritage: high
- food: medium

Example attraction preferences:

- Kathmandu Durbar Square: must-visit
- Patan Durbar Square: preferred
- One unverified attraction: excluded

### Example itinerary version

```text
version_number: 1
version_reason: initial
status: active
currency: NPR
feasibility_summary: Opening hours and entrance fees may require verification.
```

### Example expense estimate

```text
category: entrance_fee
description: Estimated attraction entrance cost
quantity: 1
unit_cost: 1000.00
total_cost: 1000.00
currency: NPR
is_assumption: true
```

### Example manual progress

```text
action_type: completed
actual_start_at: 2027-03-12 09:10:00
actual_end_at: 2027-03-12 10:30:00
actual_duration_minutes: 80
reported_location_at_action: Kathmandu Durbar Square
is_simulated: false
```

### Example disruption

```text
disruption_type: delay
delay_minutes: 45
reported_location_text: Near Patan
description: Traffic delay reported by the traveler
is_simulated: false
```

---

## 11. Design Checklist

- [x] Existing Laravel users and authentication tables are reused.
- [x] Traveler and administrator roles are represented.
- [x] Account status and preferred currency are covered.
- [x] Profile and default preferences are covered.
- [x] Destinations and destination hierarchy are covered.
- [x] Attraction categories and interests are normalized.
- [x] Attractions contain coordinates, visit duration, costs, images, and verification data.
- [x] Opening hours and date exceptions are covered.
- [x] Trekking, villages, trailheads, viewpoints, and overnight stops are supported.
- [x] Dijkstra graph nodes and edges are covered.
- [x] Bidirectional, weighted, and directed edges are supported.
- [x] OSRM geometry is not duplicated in a full routing database.
- [x] City, intercity, hiking, and trekking trips are covered.
- [x] Daily availability and travel pace are covered.
- [x] Trip interests use a junction table.
- [x] Must-visit, preferred, and excluded attractions are covered.
- [x] Weighted Scoring attributes are available.
- [x] TSP has candidate attractions and travel-cost inputs.
- [x] Itinerary versions preserve history.
- [x] Itinerary days and ordered stops support scheduling.
- [x] Route legs and route confidence are stored.
- [x] Completed, skipped, and unavailable stop states are covered.
- [x] Estimated and actual expenses are separate.
- [x] Expense categories do not require separate category tables.
- [x] Saved places are unique per user and attraction.
- [x] Manual progress and user-reported locations are covered.
- [x] Disruption reports can trigger replanning.
- [x] Completed stops can be preserved during replanning.
- [x] Calendar occasions have a dedicated table.
- [x] Demo/simulation mode can use the existing progress flags.
- [x] Admin account and data-management records are supported.
- [x] Algorithm execution evidence can be stored optionally.
- [x] Soft deactivation protects historical reference data.
- [x] No booking or payment entities are included.
- [x] No complete GIS trail-navigation database is included.
