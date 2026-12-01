# Phase 2: database compatibility and planning foundations

Completed: 2026-12-01 (Asia/Kathmandu). Authorization: the user's **"start phase 2"** instruction. Scope: the approved Phase 2 only; no account/UI/catalog/algorithm phase was started.

## 1. Objectives and implementation

Establish the actual database state, retain the original normalized schema, add only shared trip-planning metadata, and verify recovery and data-preserving upgrades.

1. Read the approved roadmap/schema and relevant Laravel migration/model/testing instructions; confirmed no additional AGENTS.md instructions.
2. Retried the existing configured connection without printing secrets. Authentication now succeeds, but selecting smart_trip_planner initially failed with 1049 because that database did not exist.
3. Connected to the same configured local server without selecting a database. It reported MySQL 8.0.46, InnoDB, strict SQL mode and foreign_key_checks=1; only information_schema, mysql, performance_schema and sys existed before test schemas were created. No alternate account or password reset was attempted.
4. Wrote two additive migrations, Trip casts/allowed planning fields, feature coverage, and a separately invoked local MySQL integration suite. All original migrations were retained.
5. Verified fresh migration and legacy-data upgrade paths in generated disposable MySQL databases before application upgrade.
6. Created the missing configured smart_trip_planner database with utf8mb4_unicode_ci and ran the 24 existing migrations unchanged. This creates missing storage for this existing project; it does not initialize another Laravel project or import another planner.
7. Captured metadata and a baseline logical backup, restored it into a separate empty verification database, and compared all 40 table rows, columns, indexes and foreign keys.
8. Applied only the two new forward migrations after confirming the live baseline had not changed since the verified backup. Verified the final schema and all four named CHECK constraints as ENFORCED=YES.

The earlier database proposal's MariaDB 10.4.32/40-table observation belongs to a different historical state. No earlier application data was found on the currently configured server. Creating the missing database cannot recover records from another server or deleted database; no such recovery/import was claimed or attempted.

## 2. Files created and modified

Created:

- database/migrations/2026_12_01_082202_add_planning_foundations_to_trips_table.php
- database/migrations/2026_12_01_082203_add_planning_constraints_to_trips_table.php
- tests/Feature/TripPlanningFoundationTest.php
- tests/Integration/MySqlPlanningFoundationTest.php
- phpunit.mysql.xml
- docs/PHASE_2_DATABASE_FOUNDATIONS.md

Modified:

- app/Models/Trip.php
- docs/ARCHITECTURE.md
- docs/DATABASE_DESIGN.md
- docs/ALGORITHMS.md
- docs/DEVELOPMENT_PLAN.md
- docs/PROGRESS.md

Not changed: .env/configuration/credentials, original 24 migrations, Composer/npm dependencies and lockfiles, auth controllers/routes, Blade/JS/CSS, existing tests, and the older specification/schema documents. Generated test/compiled-view caches may refresh normally. No packages were installed.

## 3. Actual database state

| Observation | Original baseline after restoring missing storage | Final state |
|---|---:|---:|
| Server | MySQL 8.0.46 | MySQL 8.0.46 |
| Application tables including users | 32 | 32 |
| Framework support tables including migration ledger | 8 | 8 |
| Physical tables | 40 | 40 |
| Columns across all tables | 415 | 423 |
| Applied migrations | 24 | 26 |
| Table engine / collation | InnoDB / utf8mb4_unicode_ci | Unchanged |
| Application row count excluding migrations | 0 | 0 |
| New named planning CHECK constraints | 0 | 4, all enforced |

SQL mode: ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION. The MySQL server does not expose MariaDB's check_constraint_checks variable; compatibility was established through actual DDL and rejected invalid writes instead.

All 24 baseline migration names remain applied; the two new entries are appended, with no pending migrations. Final read-only comparison confirmed all **415 original column definitions, 170 index entries and 62 foreign-key column references** are unchanged. Original non-ledger row counts remain unchanged. No user, destination, trip, or demo account was seeded.

### Added trip metadata

| Field | Definition and behavior |
|---|---|
| timezone | VARCHAR(64), defaults to Asia/Kathmandu |
| input_revision | unsigned INT, default 1; cast integer and excluded from mass assignment |
| route_type | ENUM(open, return_to_start), default open |
| end_location_text | nullable VARCHAR(180) |
| start_latitude, start_longitude | paired nullable DECIMAL(10,7) |
| end_latitude, end_longitude | paired nullable DECIMAL(10,7) |

Existing text addresses are retained; coordinates remain NULL until explicitly resolved. No address was silently geocoded. The application clock remains UTC; no saved timestamp was converted.

### Added database integrity

- trips_start_coordinates_check: both start coordinates absent, or both present within latitude -90..90 and longitude -180..180.
- trips_end_coordinates_check: equivalent end-coordinate rule.
- trips_date_order_check: end_date >= start_date.
- trips_input_revision_check: input_revision >= 1.

Coordinate predicates explicitly reject one non-NULL component. This avoids SQL's three-valued CHECK semantics accidentally allowing half-pairs. Zero coordinates and inclusive boundary values remain valid; missing data is distinct from zero.

The first migration adds fields with safe defaults/NULLs; the second validates/adds checks separately so unsupported engine versions or invalid legacy data fail visibly. An invalid legacy trip would prevent the constraint migration, requiring correction before retry; no migration silently fixes or deletes legacy values. This application baseline had no such rows.

### Destination source mapping

Keep existing destinations.verification_source, source_url and verified_at as canonical verification description/link/timestamp. Do not add duplicate source_name/last_verified_at columns just to match old prose. Attraction provenance fields remain independent and unchanged. Catalog models and presentation mapping belong to Phase 5.

## 4. Backup and recovery verification

The XAMPP MariaDB 10.4 dump client failed before producing a usable dump: it lacks the caching_sha2_password client plugin required by this MySQL server. No server authentication settings were weakened. The already installed MySQL 8.0.46 client succeeded.

Verified backup:

```text
D:\xampp\htdocs\Smart Trip Planner\storage\app\private\phase2\before-planning-foundations-mysql8.sql
65,145 bytes
SHA-256: d586dc29cab10b1c1094ab1e8370e0c2e6c0e18d7addc759e9d69567b6e638b4
```

Dump options: single transaction, no table locks, no tablespaces, no GTID state changes, no column statistics, hex blobs, explicit result file. Credentials were passed only through the child-process environment/configuration; not command-line output or documentation. Dumps and metadata are under Laravel's ignored private storage and are not committed.

Restore target: smart_trip_planner_phase2_restore_4c54860927fd, a newly created, name-guarded empty database. Restoring never targeted smart_trip_planner. Rows were compared after stable normalization; column metadata, indexes and foreign keys matched for all 40 tables. The real baseline contains migration records but no user/trip rows; preservation of populated legacy records was demonstrated separately by integration fixtures.

Private evidence files:

- storage/app/private/phase2/baseline-metadata.json — original tables, columns, indexes, foreign keys, row counts and migration names.
- storage/app/private/phase2/backup-restore-verification.json — verified dump path/hash, restore target and all 40 comparisons.
- storage/app/private/phase2/compatibility-probes.json — actual MySQL DDL/enforcement checks.
- storage/app/private/phase2/final-metadata.json — final tables, columns, row counts, migration names and enforced checks.

The verification schemas are retained for inspection. No database was dropped. Rollback was executed only for the two new migrations in a generated test database, not on application storage. Live rollback would discard these new metadata columns and requires separate approval; prefer a reviewed forward correction.

## 5. Test results

### Existing and new feature checks

Command: php artisan test. Exit 0: **21 passed, 103 assertions, 9.98 seconds**. The original 19 tests still pass. Two new tests verify safe planning defaults, server-owned revision protection, exact coordinate precision, endpoint labels and route selection. Existing phpunit.xml still forces isolated SQLite :memory: for this suite.

### MySQL upgrade and integrity checks

Command:

```powershell
php vendor/bin/phpunit -c phpunit.mysql.xml
```

Exit 0: **14 passed, 82 assertions, 89.896 seconds** on MySQL 8.0.46. This suite is invoked separately from the default feature suite. It connects using existing local MySQL settings, rejects a configured database URL/non-loopback host, and creates random smart_trip_planner_phase2_test_<12 hex digits> databases. It never resets or migrates the configured application database and does not use RefreshDatabase/migrate:fresh on MySQL. The generated database names are deliberately retained.

Covered behavior:

- Default timezone/route/revision and inclusive coordinate boundaries.
- Missing latitude/longitude in either endpoint, range violations, reversed dates and zero revision rejected by CHECK with no inserted trip.
- Invalid coordinate update rejected while the valid stored endpoint remains unchanged.
- An existing synthetic user/trip, original address and exact NPR budget survive the additive upgrade.
- Only the two new migrations are rolled back in a separately created test schema; original columns/values and 24-entry migration ledger remain intact.
- Reapply restores the new defaults and 26-entry migration ledger while original values remain identical.

### Compatibility probes

Executed only in the restored disposable verification schema, after backup comparison: enforced CHECKs; composite foreign keys with matching ENUM definitions; STORED generated columns; nullable UNIQUE active-trip keys; multiple NULL draft keys; rejection of a second active key; transactional replacement of the active row. All passed. These validate engine features, not the unimplemented production itinerary-version workflow or concurrent-promotion logic.

### Formatting and review

Pint passed on Trip, both new migrations, and both new test files. git diff --check passed. No frontend build was repeated because no frontend/build configuration changed. Provider integrations, UI changes, algorithms, final security scans, production deployment and concurrent itinerary activation are outside Phase 2.

## 6. Known issues and operational limits

- MySQL compatibility is tested on 8.0.46. CHECK migration enforces a minimum MySQL 8.0.16; a MariaDB code path exists but was not verified on this server. Do not treat historical MariaDB prose as current evidence.
- SQLite intentionally skips MySQL ALTER CHECK statements. It validates portable defaults/storage and account flows, not database-level planning enforcement.
- Timezone storage does not validate arbitrary IANA names; later Form Requests must validate them. input_revision starts at 1 but will be incremented by the future trip input-editing use cases.
- Return-to-start is stored intent; no routing/generation behavior exists yet. Free-text labels without coordinates are unresolved and cannot be routed.
- Test schemas and private verification artifacts remain available. Cleanup is not part of application migration; do not issue broad wildcard DROP commands.
- Backup clients must match the target server's authentication capabilities. Do not disable modern authentication to use the older XAMPP client.

## 7. Acceptance and next steps

Phase 2 acceptance is met: connectivity restored by creating missing intended storage; actual engine/schema documented; baseline migrations preserved; eight metadata fields and four enforced constraints migrated; legacy fixture data survives upgrade/isolated rollback/reapply; baseline backup demonstrably restorable; existing account/workspace behavior passes tests; no application reset, live rollback, seed overwrite or unrelated feature implementation.

Stop here for user review. **Phase 3 — account gaps, preferences and authorization foundation — requires approval before implementation.**
