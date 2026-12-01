# Incremental development and approval plan

Current status (2026-12-01): the approved **Phase 4 — Geographic Services implementation is delivered**, with automated/MySQL/build and substantial native-browser checks passing. Successful real Overpass ingestion remains an unmet acceptance criterion after bounded public-provider timeouts; actual imported real POIs: 0. Stop at this report and wait for user direction; no later phase is started. Earlier Phase 1–3 and Tailwind Phase 4 results remain historical. This request maps the older geographic milestone and minimal necessary catalog/saved-place support into its authorized geographic scope. Each subsequent scope still requires approval. See [approved increments](PHASE_4_GEOGRAPHIC_PLAN.md) and [completion evidence](PHASE_4_GEOGRAPHIC_REPORT.md).

## 1. Delivery rules

1. Work in the existing repository. Preserve working authentication, role boundaries, profiles, routes, credited assets and tests. Skip initialization, cloning, starter-kit installation and dependency reinstallation.
2. Complete one numbered phase at a time. Dependencies below describe order, not parallel implementation. Make the phase's smallest coherent change; avoid scaffolding unused modules.
3. At phase end, update PROGRESS with objectives, implementation, actual created/modified files, database changes, completed behavior, exact checks/results, known issues, acceptance evidence and next step. Stop for user review every time.
4. Prefer installed Laravel/PHP tools and no new packages. Tailwind and Leaflet are requested stack additions; PDF rendering is a later justified decision. Algorithms remain original native PHP. No Vue, React, Inertia, PostgreSQL, PostGIS or OR-Tools.
5. Use Form Requests, policies, services, transactions, typed result objects where useful, PSR-12 and Pint. Add tests that protect new behavior/security/math rather than mirror class declarations.
6. Never run destructive schema/data commands without explicit approval. Inspect/back up existing data; use additive migrations with verified backfills. Testing RefreshDatabase must target an isolated disposable database, never the application connection.

## 2. Phase numbering and overall scope

The 2026-12-01 geographic request controls the active work: baseline compatibility and additive storage; configured bounded providers; safe OSM import/sync/jobs/history; local discovery/nearby/saved places; road routes/matrices; reusable Leaflet/administration UI; integrated tests, live smoke and documentation. Focused provider/math/normalizer/nearby tests pass; application MySQL upgrade/import preservation and full browser/integration evidence are tracked separately. No later itinerary optimizer is implied by the matrix service. Preserve the original phase sections below as historical roadmap context.

The original documents use different Waterfall milestone numbering. This roadmap is the current execution sequence: Phase 1 combines the requested inspection and design deliverables; Phases 2–14 are incremental implementation; Phase 15 is final evaluation/hardening; Phase 16 closes operational and academic documentation. This mapping does not authorize simultaneous implementation.

Working product slices are delivered early: account foundation already exists; catalog/discovery comes before trip setup, algorithms before generation, and confirmed revisions before weather/assistant suggestions. City travel is proven before curated trekking constraints extend it.

## 3. Phase 1 — Inspection and proposed design

**Status:** analysis/documentation completed; user authorized Phase 2 on 2026-12-01.

**Objectives:** understand existing code; identify implemented requirements, reuse and debt; run existing tests; propose architecture, schema, algorithm contracts and an incremental roadmap.

**Implementation:** read specifications and source, inspect installed versions/configuration without secrets, attempt read-only database metadata, execute existing tests/build/dependency checks, write these documents and ER/DFD diagrams.

**Files created:** docs/ARCHITECTURE.md, DATABASE_DESIGN.md, ALGORITHMS.md, DEVELOPMENT_PLAN.md, PROGRESS.md, PHASE_1_AUDIT.md. **Application/configuration/database changes:** none. Build/test commands may regenerate ignored build/cache/compiled-view artifacts.

**Completed functionality:** inspection and reviewable design only; no new runtime features. **Tests:** 19 passed / 87 assertions / 29.48s; build successful; Composer validation/platform checks successful. See audit for command-level results.

**Known issues:** configured database access denied (1045); live schema unverified; competing CSS/schema/algorithm/AI-weather scope statements. Proposed resolutions are explicit in ARCHITECTURE.

**Acceptance:** evidence separates existing, schema-only, proposed and unverified work; required five documents plus audit and diagrams exist. No application source was changed during Phase 1. **Next:** Phase 2 was authorized and completed; its record follows.

## 4. Phase 2 — Database compatibility and additive foundations

**Status:** completed. See [the Phase 2 report](PHASE_2_DATABASE_FOUNDATIONS.md) for actual files, database changes, checks and acceptance evidence. MySQL 8.0.46 is verified; the missing configured database was created from existing migrations and upgraded after backup/restore verification. No configuration or credentials changed.

**Objectives:** restore intended database connectivity, establish actual schema baseline and prepare only common fields needed by later modules.

**Implementation order:** verify configured access without logging secrets; inspect server/migrations/columns/indexes/FKs/row counts; compare source; establish backup/restore and disposable database validation; add trip timezone, input revision and endpoint snapshots; record drift and supported DDL. Keep the current 40-table baseline if approved.

**Planned files:** new additive migrations, tests/Integration schema checks and database test configuration where needed, DATABASE_DESIGN/PROGRESS. Configuration edits only if a verified defect requires them; preserve other settings and secrets.

**Database changes:** narrowly scoped timezone/revision/coordinate metadata, backfilled before strict constraints; no consolidation, migration rewrite, reset or seed overwrite. Exact changes depend on live evidence.

**Checks completed:** original tests plus two new feature tests (21 total), MySQL coordinate/date/default checks and a populated fixture upgrade/isolated rollback/reapply, baseline backup/restore and capability probes. **Starting issues resolved:** credentials authenticate; the missing configured database was created. The actual server is MySQL 8.0.46 rather than the older reported MariaDB server. See the Phase 2 report for remaining operational limits.

**Acceptance:** live state documented (40 tables, 423 columns, 26 migrations); eight new metadata fields and four enforced CHECKs added; baseline rows unchanged; synthetic legacy data preserved through upgrade/rollback/reapply. Feature suite: 21 passed / 103 assertions; MySQL suite: 14 passed / 82 assertions; backup/restore and compatibility probes passed. Earlier access-denied/missing-database blockers are resolved. The 25-table consolidation was not implemented. **Next:** Phase 3 was subsequently authorized and completed; its record follows.

## 5. Phase 3 — Account gaps, preferences and authorization foundation

**Status:** completed. [Phase 3 report](PHASE_3_ACCOUNTS.md) records the actual files, migration, preservation evidence, checks and limits. Current login/role behavior is retained; new Form Requests/services, policies, weighted defaults, supported currencies, transport selection and self-service password security are implemented.

**Objectives:** retain existing auth and complete account/profile gaps needed by planning.

**Implementation order:** extract current validation into Form Requests with equivalent behavior; add focused profile service; supported currencies and default transport/interests; password-change workflow with current-password validation; policies and owner/role capabilities for the upcoming modules. Establish sensitive-account update/reauthentication behavior. Email verification/2FA remain optional outside this baseline.

**Planned files:** existing Auth/Traveler controllers, app/Http/Requests, app/Services/ProfileService.php, policy classes as resources become real, User/UserPreference relationships, profile/settings Blade, feature tests.

**Database changes:** user_interest_preferences pivot with composite PK, FKs and an enforced MySQL 0..1 weight CHECK; 41 live tables/428 columns/27 migrations. Existing account rows were preserved. Optional avatar upload was not included. No public role escalation. Actual email delivery remains unverified with the log mailer.

**Checks:** feature suite 59 passed / 368 assertions / 10.43s; MySQL suite 15 passed / 104 assertions / 34.587s; Pint, Blade compilation, route enumeration and diff checks passed. Backup restored separately and original rows/columns verified before the live additive migration. An initial Blade rendering test failed and led to correcting mixed PHP directive syntax before final passing runs. **Limits:** catalog choices populate in Phase 5, full responsive/browser assessment is Phase 4, and live email delivery is unverified.

**Acceptance:** account operations use validated fields, preserve hashes/session/role behavior and ownership, reject role injection, and persist planning defaults. **Next:** stop; Phase 4 approval.

## 6. Phase 4 — Tailwind Blade design system

**Status:** Tailwind conversion implemented and automated checks passed. Browser visual acceptance remains pending because the available Computer Use tools could not complete browser inspection; see [Phase 4 report](PHASE_4_TAILWIND.md). This status is not full acceptance.

**Objectives:** meet requested Tailwind stack while preserving the visual direction and working screens.

**Implementation order:** add compatible Tailwind tooling after version verification; map existing colors/spacing/Inter to theme; convert layouts, shared components, landing/auth/profile/dashboards; replace Bootstrap menu behavior; make active navigation route-aware; normalize product naming; remove Bootstrap after conversion verification.

**Files changed:** package.json/lock, vite.config.js, resources/css/app.css, resources/js/app.js, all existing Blade layouts/components/pages, README and maintained docs. Created shared brand/workspace templates, navigation.js, a built-in Node navigation test file, a PHP rendered-navigation test and the Phase 4 report. Exact inventory is in the report.

**Database changes:** none. **Checks passed:** 67 PHP feature tests / 418 assertions; 5 JavaScript behavior tests; production build; Blade compilation; changed PHP formatting; JS syntax; no remaining Bootstrap dependency/import/hooks. **Checks pending:** native browser appearance, overflow, keyboard/password interaction and visual validation feedback at 320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920 px. DOM/event doubles do not replace these checks.

**Known blocker:** browser connector timeouts, followed by native Computer Use stopping because it could not verify the current browser URL. No further UI automation was attempted. **Acceptance:** code/build/server/event checks are satisfied; responsive visual acceptance is unverified. **Next:** stop for review and completion of the visual check; Phase 5 still requires approval.

## 7. Phase 5 — Catalog, administrator CRUD and Nepal data

**Status / completed functionality / tests:** not started; migrations and marketing teasers only exist.

**Objectives:** manage/browse real destinations, attractions, categories/tags, coordinates, ratings, fees, durations, hours and saved places.

**Implementation order:** add relationships/models, admin Form Requests/policies and thin CRUD controllers; deactivation and data provenance; opening-hours/split/overnight/date-exception rules; paginated public discovery/details/filtering; traveler favorites; idempotent Nepal demo seeders with explicit sample versus verified values.

**Planned files:** catalog/schedule/SavedPlace models, admin/discovery controllers, services/requests/policies, catalog/admin Blade screens, seeders/factories, feature tests.

**Database changes:** only catalog fields/interval keys/provenance defined in DATABASE_DESIGN; retain existing table names and referenced history. Run seeders only on approved targets; do not overwrite existing curated values.

**Checks:** CRUD validation, guest/traveler/admin boundary, inactive visibility, duplicate OSM/slug protection, source labels, hour exceptions, coordinate/rating/fee bounds, seed repeatability and favorites ownership.

**Known issues:** genuine prices/hours/scores need sources; fixture data must be marked demo. **Acceptance:** Kathmandu/Patan/Bhaktapur/Pokhara discovery is DB-backed; authorized admins maintain reference data; unsupported/unverified facts remain visible as such. **Next:** stop; Phase 6 approval.

## 8. Phase 6 — Maps, geocoding and supported routing adapters

**Status / completed functionality / tests:** not started; no external provider integration verified.

**Objectives:** provide Leaflet/OSM maps, markers, nearby search, Nominatim search, OSRM routes/matrices, caching and graceful errors.

**Implementation order:** define routing/geocoding contracts and immutable result units/status; configure approved endpoints/profile and current provider usage policies; implement adapters with bounded HTTP/cache/rate limits; add map pins/search/markers/popups and routing preview; distinguish nearby from supported detours.

**Planned files:** app/Integrations/{Routing,Geocoding}, TravelMatrixService, safe config/services additions, bounded request endpoints, resources/js/maps.js, map Blade component and tests. Leaflet is a requested library, not an algorithm dependency.

**Database changes:** generally none beyond approved endpoint/catalog metadata; API caches reuse database cache. Saved route evidence is added with generation, not as mutable catalog truth.

**Checks:** HTTP fakes for timeout/429/malformed/unreachable responses, coordinate ordering/directed matrix mapping, cache identity/TTL behavior, marker escaping and attribution; optional live smoke results separate from deterministic tests.

**Known issues:** public endpoints have no assumed production SLA, walking/trekking coverage must be explicit. **Acceptance:** supported road routes show sourced geometry and metrics; errors never become zero travel; manual pin flow remains usable. **Next:** stop; Phase 7 approval.

## 9. Phase 7 — Trip drafts, constraints and cost configuration

**Status / completed functionality / tests:** not started; existing Trip only supports dashboard reads/basic writes.

**Objectives:** traveler-owned trip CRUD/wizard, mandatory destinations/attractions, day availability, transport and lodging/meal budget inputs.

**Implementation order:** draft versus generate validation contracts; owner policies; type/destinations/endpoints/dates/travelers; currency/budget; interests/priorities/locks; daily/rest settings; effective-dated transport cost assumptions; lodging rooms/nights and food allowances. Copy user defaults into the trip without retroactively changing saved inputs.

**Planned files:** Trip and preference/pivot models, TripController/Form Requests/TripPolicy, TripService, wizard/overview/list views, admin transport/rate management, tests.

**Database changes:** trip_destinations and trip_day_availabilities; documented allowance/basis/route-selection fields; explicit nullable draft fields if incomplete drafts are accepted. Every input change advances a revision.

**Checks:** cross-user and nested references, incomplete draft persistence, invalid dates/day limits, supported coordinates/modes, mandatory/excluded conflict, party/room/night arithmetic and exact money parsing.

**Known issues:** present dates are non-nullable, multi-destination coverage absent, current rates lack party basis. **Acceptance:** complete valid trip input can be assembled, updated and reviewed with transparent mandatory/optional cost assumptions. **Next:** stop; Phase 8 approval.

## 10. Phase 8 — Original PHP calculation and optimization routines

**Status / completed functionality / tests:** not started; no algorithm correctness results exist.

**Objectives:** implement content filtering/cosine, weighted scoring, knapsack, Haversine, grouping, nearest neighbor, directed 2-opt, and curated Dijkstra.

**Implementation order:** immutable input/results and numeric contracts; similarity/ranking; fixed-cost reservation and exact/bounded knapsack; proximity/grouping; curated paths and matrix-based route improvement; deterministic explainability and runtime limits. Follow ALGORITHMS for edge cases and asymmetric reversal handling.

**Planned files:** app/Algorithms and app/Data, small orchestration services, tests/Unit, fixture datasets; add Unit testsuite to phpunit.xml because currently only Feature is configured.

**Database changes:** none needed for pure algorithms; future persisted measurements belong to generation phase. **Checks:** hand-calculated fixtures, small brute-force subset/path oracles, numeric bounds/ties/zero/missing data, fixed endpoints, disconnections, non-worsening feasible route, resource caps.

**Known issues:** knapsack surrogate excludes order-dependent route costs; heuristics do not prove global optimality. **Acceptance:** all routines have original PHP implementations, deterministic outputs and measured correctness tests; no library implements their math. **Next:** stop; Phase 9 approval.

## 11. Phase 9 — Integrated generation, scheduling and version persistence

**Status / completed functionality / tests:** not started; no generated itinerary exists.

**Objectives:** join recommendation, budget and route engines into feasible day-wise generation with durable jobs and safe saving.

**Implementation order:** build snapshot input factory, lifecycle/idempotency records and queued job; reserve mandatory coverage/costs; score/select/group/route/schedule; add breaks/time windows/endpoint travel; bounded repair; independent validator; persist draft versions/measurements/estimates; confirmation and atomic active-version promotion.

**Planned files:** generation/run/itinerary/estimate models, generation service/job, ScheduleBuilder/FeasibilityValidator, version service, generation/activation requests and policies, status/results views and tests.

**Database changes:** generation_runs; version/route/day/lock/snapshot fields and constraints in DATABASE_DESIGN; one-active uniqueness; algorithm measurement names. Verify on actual supported engine and preserve legacy rows.

**Checks:** integration fixture with complete daily schedule and exact budget, impossible mandatory visits, unknown costs/routes, closed/split/overnight hours, meal/rest/day limits, job retry/idempotency, stale input, two simultaneous promotions, no active-plan change on failure.

**Known issues:** no validator alone can create missing real-world data; incomplete evidence must be explicit. **Acceptance:** every successful plan passes all hard constraints and has reasons/provenance; infeasible input returns diagnostics; engine works without generative AI. **Next:** stop; Phase 10 approval.

## 12. Phase 10 — Interactive itinerary, calendar and editing

**Status / completed functionality / tests:** not started; no itinerary workspace exists.

**Objectives:** map/timeline/day/month navigation, cost visualization, manual add/remove/reorder/locks, comparison and history.

**Implementation order:** owner-scoped read projections; responsive workspace/day agenda/calendar; ordered map markers and real geometry; stop editing and drag/drop with keyboard/button alternatives; draft revision, validation/conflict UI, user confirmation; verified informational occasion CRUD/display.

**Planned files:** itinerary/edit/calendar controllers/requests, ItineraryEditingService/CalendarService, JS modules and Blade components/views, occasion model/admin UI and tests.

**Database changes:** reuse itinerary/version/schedule/occasion tables and fields from Phase 9; introduce only missing explicit edit-revision metadata. **Checks:** authorized nested endpoints, no duplicated/dropped stop during reorder, locks/mandatory items preserved, stale edits rejected, revalidated budget/hours, calendar timezone/date selection, desktop/mobile interactions.

**Known issues:** client order is untrusted; verified event records do not imply closure. **Acceptance:** edits create reviewable feasible revisions; old versions remain unchanged, markers distinguish planned versus optional places, all essential actions work without drag/drop. **Next:** stop; Phase 11 approval.

## 13. Phase 11 — Trekking, progress and disruption replanning

**Status / completed functionality / tests:** not started; source schema only exists.

**Objectives:** curated ordered trekking plans, manual progress/location/delays, comparison-based replanning and isolated demonstration mode.

**Implementation order:** admin graph/trek route/stage management; verified stage sequence/constraints and access transfers; manual visit transitions and reported location/time; immutable event history; remaining-time/cost replanning; simulation clock/events clearly segregated; explicit acceptance of replacement plan.

**Planned files:** Graph/Trekking services and models/admin forms, TripProgressService/ReplanningService, progress/disruption requests and policies, demo/progress/comparison screens and tests.

**Database changes:** progress location/timestamp/logical stop identity additions as specified; reuse route/stage/visit/disruption schema. Preserve completed facts and actual expense identity across versions.

**Checks:** 45-minute overrun, closure/skip/no-path, walking-hour limits, fixed stage order, completed/locked stop preservation, last reported origin, no duplicate spending, old version unchanged before/after acceptance, demo isolation.

**Known issues:** no complete trail GIS, live GPS or safety guarantee. **Acceptance:** curated city and trekking disruptions produce valid proposed remaining plans or useful infeasibility; road estimates never masquerade as trail routes. **Next:** stop; Phase 12 approval.

## 14. Phase 12 — Open-Meteo weather-aware alternatives

**Status / completed functionality / tests:** not started; extension over design.md's original baseline.

**Objectives:** forecast context and weather-aware alternative proposals while preserving saved user intent.

**Implementation order:** Open-Meteo adapter/cache with verified current contract; coverage/expiry and unavailable states; documented weather-to-suitability rules; alternative indoor/appropriate activity selection; queue recalculation for affected unlocked portions; comparison/confirmation.

**Planned files:** WeatherProvider/OpenMeteo adapter, WeatherAssessmentService, relevant jobs/config/view states and tests. **Database changes:** source/forecast evidence in immutable generation/version snapshots; only minimal additional disruption linkage if required.

**Checks:** HTTP fakes, expired/out-of-horizon/partial forecast, unavailable provider, unchanged saved plan pending acceptance, valid alternative route/time/budget, locks/completed items and user rejection.

**Known issues:** forecast coverage is limited; this is planning context, not a safety assessment. **Acceptance:** alternatives are based on available forecast evidence and the same feasibility validator; provider failure preserves functional deterministic generation. **Next:** stop; Phase 13 approval.

## 15. Phase 13 — Natural-language planning and optional assistant

**Status / completed functionality / tests:** not started; optional provider support is an explicit extension.

**Objectives:** extract travel inputs, offer conversational recommendations, assist modifications and explain optimization decisions without making AI essential.

**Implementation order:** deterministic rule-based parser/conversation state and clear unsupported/ambiguous-input prompts; database-backed recommendation/explanation tools; optional provider-neutral adapter enabled through configuration; validate returned structured fields/IDs; present proposed changes for review through existing services.

**Planned files:** PlanningAssistantService, deterministic parser, app/Integrations/AI contracts/adapters, assistant controller/requests/policies, Blade/JS conversation UI and tests. No SDK is necessary unless a concrete provider requirement justifies it.

**Database changes:** none by default; use bounded session context and existing proposed-input/version records rather than add a transcript store automatically. **Checks:** unrecognized place/date/budget ambiguity, invalid IDs, prompt injection, provider failure, permission boundaries, optional provider disabled, no invented fees/hours, no saved-plan mutation before confirmation.

**Known issues:** unrestricted natural language is ambiguous; never silently convert uncertain text into dates/budget or claims of availability. **Acceptance:** core works with no AI key; assistant explains real algorithm diagnostics and submits only validated proposals. **Next:** stop; Phase 14 approval.

## 16. Phase 14 — Expenses, reports and PDF export

**Status / completed functionality / tests:** not started; no expense/export workflows exist.

**Objectives:** actual expense tracking, estimate/actual category and day comparisons, accommodation/transport breakdowns, and usable PDF download.

**Implementation order:** owner-authorized expense CRUD; exact totals/currency and already-spent reconciliation; accessible budget charts/tables; printable itinerary with map-independent fallback; select minimal PHP PDF renderer if native PDF download cannot be met with installed tools; authorized export with limitations/source notes.

**Planned files:** ExpenseController/requests/policies, Budget/Export services, expense/report/export Blade, visualization JS if needed, renderer integration and tests. **Database changes:** retain separate estimates/actuals; add only required cost-basis/source fields not already supplied in Phase 7/9.

**Checks:** cross-user expense/export denial, wrong-trip stop/version references, exact integer/decimal totals, no double-count of completed estimates and actuals, multi-page PDF content/layout inspected, unavailable map geometry fallback.

**Known issues:** browser print-to-PDF alone does not establish a server PDF download. **Acceptance:** traveler can record spending, understand remaining estimate, and download a readable authorized itinerary PDF; no booking/payment flow. **Next:** stop; Phase 15 approval.

## 17. Phase 15 — Security, data quality, performance and evaluation

**Status / completed functionality / tests:** not started; Phase 1 is not a full security audit.

**Objectives:** audit completed workflows, fix verified defects, optimize measured bottlenecks and produce reproducible evaluation.

**Implementation order:** full test matrix/negative boundaries; dedicated security review and dependency advisory checks; safe admin account/data-quality/reporting features; EXPLAIN and query-count profiling; bound provider calls/matrix sizes; benchmark algorithm fixtures with/without cache; fix and retest proven issues.

**Planned files:** targeted fixes only, meaningful tests, data-quality/admin reports and evaluation documents; any dedicated security workflow follows its applicable skill. **Database changes:** targeted indexes/constraints after measured plans and disposable DB validation; no speculative infrastructure rewrite.

**Checks:** ownership/CSRF/XSS/uploads/SSRF/rate limits and secrets, concurrent acceptance and retry, MySQL integrity, responsive keyboard/map/timeline/calendar flows, baseline versus optimized route/time/utility/budget and reproducible runtime.

**Known issues:** no global-optimum or universal performance guarantee; production provider capacities need evidence. **Acceptance:** no unresolved release-blocking validated defect; every successful plan has zero hard violations; actual reports identify residual limitations and measured operating limits. **Next:** stop; Phase 16 approval.

## 18. Phase 16 — Manuals, deployment and handover

**Status / completed functionality / tests:** not started; current README is minimal.

**Objectives:** align documentation with the implemented application and provide reproducible deployment and defense material.

**Implementation order:** update README/install guide; final data dictionary/ERD/DFD; algorithm descriptions/pseudocode/test and benchmark results; traveler/admin manuals; environment variables with safe examples; deploy procedure, workers/scheduler, HTTPS/cache/mail, provider attribution/terms, backups/recovery and rollback; clean-environment smoke test and screenshots.

**Planned files:** README.md, docs/INSTALLATION.md, USER_MANUAL.md, ADMIN_MANUAL.md, DEPLOYMENT.md, evaluation/test records; update the five maintained design/progress files and migration data dictionary. **Database changes:** none unless a verified deployment defect returns for separately scoped correction.

**Checks:** install/upgrade with existing data preserved, route/build/test smoke checks on approved target, queue and mail verification, authorized PDF, documented offline/provider outage behavior, backup restore on disposable storage.

**Known issues:** deployment environment and credentials/provider plans are not yet specified; choose concrete hosting instructions when known. **Acceptance:** the user can install, operate, maintain and explain the system from actual documentation; no invented test/evaluation results. **Next:** final review and user acceptance.

## 19. Phase 1 baseline decisions and approval gates

- Approve the modular Laravel/Blade/native-PHP architecture and the sequential roadmap.
- Approve preserving and additively extending existing tables instead of implementing the unapproved 25-table consolidation.
- Approve the dedicated Bootstrap-to-Tailwind conversion while retaining design.md visual direction.
- Approve the additional requested supporting algorithms and the explicit later weather/assistant extensions, with the engine always independent of generative AI.
- Phase 2 was authorized by "start phase 2" and is complete. Subsequent phases still require their own approval. Credentials must not be pasted into documentation or chat.

No later phase starts automatically when the preceding one passes. Every phase closes with the evidence and approval boundary recorded in PROGRESS.
