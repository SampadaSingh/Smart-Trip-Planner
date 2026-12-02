# Reviewed planning catalog

Implemented 2026-12-02, extending the source review/promotion workflow. The configured live database was not migrated or populated during this step.

## Administrator workflow

1. After a separately authorized deployment, apply the additive migration `2026_12_02_104758_extend_reviewed_catalog_planning_metadata.php`. It is currently pending on the live database. Do not run the test fixture as a live seeder.
2. Open **Planning references**, or Geographic data > Attraction categories / Interest tags / Transport modes / Transport rates. Create, edit or deactivate references. Deactivation preserves IDs and relationships; no reference deletion endpoint was added.
3. Use the existing source review screen to promote a suitable source with explicit destination/category assignment. Repeated promotion still leaves an existing attraction unchanged.
4. Edit the attraction's duration, fee/currency/basis, accessibility evidence, coordinate provenance/review date, interest weights and structured schedule. Unknown values may remain incomplete; readiness explains the missing evidence.
5. Save and reopen. Use **Opening hours for a date** to inspect effective local opening windows and exceptions. The public attraction detail page also shows unknown costs, readiness reasons and dated opening windows.

Reference routes: `GET/POST /admin/geographic/references/{kind}`, `GET .../create`, `GET .../{reference}/edit`, `PUT .../{reference}`. Allowed kinds are `categories`, `interests`, `transport-modes`, `transport-rates`. Existing source-category creation routes remain compatible. All writes use active-administrator middleware, Form Requests, policies and transactional services with activity logs.

## Cost and interest semantics

- `entrance_fee=NULL` means unknown. A sourced `0.00` means a known zero entry fee. Fees retain DECIMAL storage; inputs reject negative values, scientific notation and more than two fractional digits. No currency conversion or party-cost expansion is performed here.
- `fee_basis` is explicitly `per_person` or `per_group`; supported currency denominations come from the existing currency allowlist. Source notes record applicability and assumptions; duration has separate source notes.
- `attraction_tags.weight` is nullable DECIMAL(5,4). Existing associations receive no invented weight during migration. Administrator weights range from zero to one; active associations need reviewed weights, with at least one positive weight for readiness. Inactive tags remain attached and visible but do not contribute to readiness.
- Omitted tag/schedule collections preserve their existing values. The HTML editor submits explicit presence markers; blank tag weights remove an association. Submitted schedule collections replace that collection atomically while the attraction is locked. Source identity, parent attraction IDs and saved-place relationships are retained.

## Structured schedules

Raw OSM text stays in `attractions.opening_hours`. It is read-only in the administrator planning editor, and even an attempted null overwrite is rejected. Source synchronization can refresh that source evidence; it does not write structured schedule tables.

The existing `attraction_opening_hours` and `attraction_date_exceptions` tables gain `interval_order`, `is_all_day` and `closes_next_day`. Their unique keys now include interval order. Legacy rows/IDs/times remain unchanged; attraction `hours_status` defaults to `unknown`, so ambiguous legacy times are not silently certified.

- Weekdays use 0=Sunday through 6=Saturday. Each weekday/date may have up to eight intervals. Weekly submissions are capped at 56 rows; date exceptions at 100 rows.
- Normal intervals require HH:MM wall times with closing later than opening. Overnight is explicit and must close earlier on the following date, keeping the interval shorter than 24 hours. Use all-day for a full local calendar day. Closed/all-day rows have no times or overnight flag and must be the only row for that weekday/date.
- Weekly intervals are anchored to their opening weekday. A closed weekday means no new opening starts that day; a previous night's interval may still continue into it.
- A date exception overrides the entire local civil date, including incoming overnight spill. Closure dates therefore suppress spill from the previous night. Special dates may have multiple nonoverlapping intervals. An exception's own overnight interval may continue into the next date unless that date has an exception.
- Overlap checks cover same-day, adjacent-day and Saturday/Sunday wrap, plus exception spill into the following weekly schedule. Touching interval endpoints are allowed. Dates on active rates use a separate inclusive-period overlap rule.
- Reviewed schedules require explicit rules for all seven weekdays, a valid IANA timezone, source notes, a schedule verification date and verification dates on every exception. Unknown/draft/incomplete schedules return `status=unknown`, never always-open. Closed and open statuses are distinct.

`OpeningHoursService::forDate(Attraction, 'YYYY-MM-DD')` returns status, timezone and ISO-8601 windows clipped to that civil date. An overnight window can appear in two dated responses; callers scheduling a cross-midnight visit must consider both dates. `OpeningHoursService` supplies availability evidence, not the future `ScheduleOptimizer` algorithm. Unusual DST transitions have not received dedicated acceptance testing; browser/fixture checks used Asia/Kathmandu.

## Readiness contract

`PlanningReadinessService::check()` returns `ready`, `status` (`ready`/`incomplete_data`), structured missing-reason codes/messages and its scope. The admin catalog list/editor, public attraction page and attraction JSON detail endpoint expose the result. Marker/search summaries do not eager-load every schedule or interest relation.

Readiness requires an active attraction/destination/category, administrator verification, coordinates with origin/entrance notes and a verification date, a positive sourced duration, an explicit known fee with currency/basis/source, accessibility evidence, reviewed active interest weights and a complete reviewed structured schedule. Missing data is reported rather than inferred from raw OSM tags or defaults.

This is catalog-evidence readiness. It does not certify that a place is open on a requested date, that a route exists, that a party budget is feasible, or that an itinerary can be generated. Dated closure checks remain necessary, as do transport pricing, supported route matrices and later schedule validation.

## Transport boundaries

Transport references retain existing `transport_modes` and `transport_rates`. A nullable mode `routing_profile` is explicitly mapped by an administrator to a configured OSRM dataset profile. There is no automatic mapping from a mode name/code. Unsupported/unmapped/inactive references are retained for administration but excluded from traveler choices and rejected on preference selection. The configured provider currently exposes only `driving`; no walking, cycling, transit or trekking capability was added.

Rates record method, explicit required fare components, currency, `fare_basis` (`per_person`/`per_vehicle`), effective dates, source notes and verification date. A per-person method requires a per-person basis. Active rates require source/verification evidence and a supported active mode. Missing required fare components are rejected; unused components are structurally zero, and a missing optional minimum fare remains null. Pricing calculations and missing-minimum-fare policy for future itinerary costing are not implemented here.

Active periods for the same mode and destination scope cannot overlap; end dates are inclusive. A destination-specific rate and an all-destination fallback may coexist. No rate-selection, FX, fare-sharing or costing algorithm is claimed. Mode-row locks serialize rate-period checks; multi-process/provider concurrency was not independently exercised.

## Migration and fixture evidence

The additive migration reuses all existing catalog/reference tables and adds only the required metadata and interval capacity. New unique interval keys are installed before old keys are removed so MySQL retains a supporting foreign-key index. Rollback refuses populated new metadata, overnight/all-day semantics or multiple intervals; use a forward correction after real review data exists. Rollback/reapply tests ran only in isolated SQLite and generated MySQL storage.

`tests/Support/PlanningCatalogFixture.php` creates three clearly labeled synthetic attractions in one synthetic destination, an interest/category, a supported driving reference and a sourced synthetic fixed rate. It refuses non-testing or unrecognized database targets. Its fees, durations, hours and provenance notes are test values, not evidence about Nepal attractions. There is no live fixture seeder or operational dataset supplied by this step.

See [PROGRESS.md](PROGRESS.md) for actual test/build/browser results and unchanged live data counts. Genuine operational fees, durations, accessibility, entrances, schedules and transport rates still need administrator research and review.
