# Regional PBF catalog import

The application now supports the original requested shortcut:

```powershell
php artisan osm:import NP
```

This dispatches to `php artisan osm:import-pbf NP`. Both download the configured Nepal Geofabrik extract if no cached snapshot exists, extract supported categories, and import sourced destinations and attractions. The command runs synchronously in the terminal; no queue worker is required. Keep the terminal running. Existing `osm:import --city=...` Overpass behavior remains available.

**Implementation verification did not run a regional download or live catalog import.** Only synthetic fixture processing and isolated database tests were performed. The full Nepal workload, its disk usage and duration remain unmeasured.

## Local prerequisites

Python 3.13, curl and a private virtual environment containing pyosmium 4.3.0 were prepared on this workspace. For another checkout or server, install Python 3.9+ and curl, then run from the project directory:

```powershell
python -m venv storage/app/private/osm-venv
& 'storage/app/private/osm-venv/Scripts/python.exe' -m pip install -r scripts/osm/requirements.txt
```

On Linux use `storage/app/private/osm-venv/bin/python` for the pip command. The platform-specific environment path is the configuration default. `OSM_PBF_PYTHON` and `OSM_PBF_CURL` optionally override executable paths. Restart/rebuild cached Laravel configuration if changing these settings.

The command below checks dependencies only, without downloading or importing:

```powershell
php artisan osm:import-pbf NP --check
```

Reserve several GB of free private storage for the extract, disk-backed node location index and normalized stream. The supported download cap is 2 GiB; the entire planet is outside this importer’s scope. No new database migrations are required beyond the existing geographic migrations.

## Commands to run later

Preview first (downloads/extracts locally but writes no destination, attraction or import history):

```powershell
php artisan osm:import-pbf NP --dry-run
```

Import using that cached extract:

```powershell
php artisan osm:import NP
```

Use your own downloaded Nepal snapshot:

```powershell
php artisan osm:import-pbf NP --file="C:\data\nepal-latest.osm.pbf"
```

Continue an interrupted run using its ID from geographic admin history:

```powershell
php artisan osm:import-pbf NP --resume=123
```

Refresh from the upstream snapshot, then upsert existing OSM identities:

```powershell
php artisan osm:import-pbf NP --refresh
```

`--refresh` cannot be combined with `--file` or `--resume`. For interruption recovery, resume reuses the run's exact normalized stream and checks its SHA-256. Completed snapshots can be imported repeatedly without duplicate OSM identities. Import does not delete or deactivate records absent from a newer snapshot. Partial status and exit code 1 explicitly report omissions; an end-of-file partial run has no remaining records for resume to repair. Review omissions or prepare a corrected/new snapshot.

## Data and recovery behavior

- `config/osm-pbf.php` allowlists `NP` to [Geofabrik's Nepal extract](https://download.geofabrik.de/asia/nepal.html). There are no client-provided download URLs. curl supports resuming `.part` downloads; the publisher's MD5 is verified over HTTPS before finalizing. Local files are operator-provided and fingerprinted with SHA-256. If the upstream snapshot changed during a partial download, checksum failure stops processing; remove only the reported `.part` file before retrying.
- The helper scans nodes/ways and assembles multipolygon/boundary relations using [pyosmium](https://docs.osmcode.org/pyosmium/latest/reference/Handler-Processing/). It writes a private NDJSON stream with a completion footer, source timestamp when present, and extraction omission counters. Intermediate extraction is never imported. Node locations use disk storage rather than loading the whole country into PHP memory.
- Named `place=city/town/village` nodes inside the configured Nepal envelope create minimal unverified destination records. IDs/source URLs make this repeatable. Existing sourced destinations are reused without overwriting edits. The envelope is a coarse regional sanity check, not an exact national boundary; local input must actually be a Nepal extract.
- POIs map to the nearest active imported locality within 25 km using native Haversine and a geographic grid. This is approximate locality association, not administrative containment. Existing attraction destination assignments are preserved. Unmatched POIs are counted as skipped rather than forced under an unrelated destination.
- OSM nodes retain their coordinates. Way and assembled relation coordinates are bounding-box midpoints (`osm_center`), not verified entrances or necessarily points inside a polygon. Non-area relations are counted as unsupported; missing/unassembled geometry is reported. No fabricated hours, photos, fees, ratings or descriptions are added.
- PHP reads one line at a time, processes at most 200 POIs per checkpoint, and reuses the existing normalizer and persistence method. OSM identity, saved-place IDs, curated values and missing-value preservation use the existing importer rules. A database transaction commits the batch and checkpoint together. One private process file lock prevents overlapping PBF commands on the same host; the existing geographic cache lock serializes persistence with Overpass imports. Run the importer on one designated host when storage is not shared.
- `osm_import_runs` stores source hashes, local manifest path, extraction counters, progress, timestamps, errors and status. Admin history exposes these runs; resume is console-only. Raw normalized records remain in ignored private storage, outside the web root. Do not delete a run's normalized stream while it may need resume. Successfully imported partial batches remain available after a later failure.
- Attribution and ODbL obligations from the existing geographic services documentation continue to apply. This populates the local destination/attraction catalog; route calculation, geocoding and map tiles still use their configured services.

## Verification

PHP coverage is in `tests/Feature/PbfImportTest.php` and the existing `OsmImportTest.php`. Python coverage is `tests/Python/test_pbf_extract.py`, which writes a tiny synthetic PBF in a temporary directory and exercises the actual extractor. It never downloads regional data or touches the live database.

Verified 2026-12-01: full PHP suite **216 tests / 1,037 assertions passed**; synthetic PBF extraction **1 test passed**; scoped Pint and whitespace checks passed. Read-only live database verification still showed **0 destinations / 0 attractions**. The importer was not executed against Nepal data. No schema changes or migrations were needed for this follow-up.
