# Proposed system architecture

## Current implementation: trips and itineraries (2026-12-24)

A Laravel monolith with Blade pages, small vanilla JavaScript modules and a database queue. This section reflects the code; the dated revisions and numbered proposal sections below are kept as history.

```mermaid
flowchart LR
    B[Trip, Explore and itinerary pages] --> C[TripController and ItineraryController]
    C --> D[TripDraftService: settings, Saved choices, revision]
    C --> R[ItineraryGenerationRuns: request, activate, edit]
    C --> S[ItinerarySync]
    R --> Q[(itineraries queue)]
    Q --> J[GenerateItinerary job]
    J --> G[ItineraryGenerator or TrekPlanner]
    R --> W[ItineraryProposalWriter]
    S --> R
    D --> DB[(MySQL)]
    W --> DB
    C --> T[TripItineraries: derived trip state] --> DB
    B -. progress popup polls .-> C
```

- Workflow, sync, revision rules and queue: [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md).
- Tables and statuses: [DATABASE_DESIGN.md](DATABASE_DESIGN.md#trip-and-itinerary-tables-as-implemented).
- Address and typography conventions: [UI_IMPLEMENTATION.md](UI_IMPLEMENTATION.md#addresses-and-typography).

Two statements in older sections no longer hold: runs are not named `running`, `succeeded` or `infeasible`, and the active itinerary can be replaced without an explicit activation, but only by the Saved choices sync, which keeps the earlier version.

## Implemented Step 6 revision — itinerary-first workflow (2026-12-02)

Trip creation uses explicit location search through the existing authenticated Nominatim endpoint. Readable result buttons capture hidden validated coordinates; editing a location label clears its coordinates to prevent a stale label/point pair. Existing unresolved drafts remain stored and generation asks the owner to select a search result. No new geocoder or map dependency was introduced.

`ItineraryInput` now discovers active curated attractions in the selected destinations without requiring manual stop selection. It preserves every explicit choice, including mandatory visits and exclusions. A bounded catalog pool (up to 60 candidates including explicit choices, distributed across destinations) is checked for reviewed evidence. Automatic candidates reuse `ItineraryGenerator::rankCandidates` and the existing weighted scorer. The shortlist reserves destination coverage and fits within the existing 20-point road matrix budget, including endpoints and overnight bases. Catalog omissions and missing destination coverage are exposed; a bounded shortlist is not an exhaustive search of all possible attractions. No source POIs are automatically promoted or treated as reviewed attractions.

The unchanged native selection/grouping/routing/scheduling algorithms consume the captured dates, daily hours, pace, interests, whole-party costs and selected road profile. The generation adapter revision is `reviewed-road-v2` so queued older inputs cannot be mistaken for the revised workflow. Proposals and explicit activation continue through the existing queue, revision and ownership checks. Saving an optional attraction preference requires a new proposal to validate feasibility; it never edits an active itinerary silently.

The trip page prioritizes generation. Generated plans render a dated timeline alongside the existing Leaflet map, with shared day colors and sequential geographic stop numbers; waiting and rest blocks stay visible without consuming map marker numbers. Mobile Day/Map controls reuse the same map. Exploration is a separate context, and the standalone Explore page defaults to curated attractions; raw OSM discovery remains an explicit catalog choice. Trip-aware Explore initially selects a trip destination. Manual road preview remains available as a secondary tool.

Saved route geometry is used when valid. For matrix-only saved legs, `itinerary-roads.js` requests only the consecutive saved endpoint pairs from the existing OSRM route endpoint, sequentially for the selected day. Per-page promise caching coalesces repeated requests and backend provider caching remains in place. Fresh previews have their own distance/time labels and never rewrite saved schedules or cost evidence. Unsupported, invalid, missing-coordinate and unusually long (>1,000 km) results are withheld with an affected-leg explanation. The threshold is a display precaution, not route correction or a guarantee about shorter roads. No road result is represented as a trekking trail or replaced by a proximity line.

Map initialization remains guarded by element identity. Generated itineraries bypass marker clustering and use only their own stop layers. Explore retains clustering for discovery, while map movement no longer automatically fires viewport searches; Search this area is explicit. Existing tile configuration and its fallback/error notices are retained. The optional existing MapTiler SDK remains the largest frontend chunk; this revision does not replace the configured provider.

Verification and the live catalog/reference-trip limitations are recorded in [PROGRESS.md](PROGRESS.md). There are no schema changes or new production endpoints. The browser harness is a loopback-only PHP test router using a guarded temporary SQLite database and synthetic HTTP responses; its automatic test login is never registered as an application route.

Persisted generation (Step 5, 2026-12-02) reuses the draft revision, reviewed catalog and native algorithms. The app captures inputs before enqueueing on the `itineraries` database queue. The worker computes a priced road timetable and independently validates it before transactional proposal writes. Explicit activation locks the trip and checks current ownership, revision and expected active version. See [implementation and limits](PROGRESS.md).

Trip-draft increment (Step 3, 2026-12-02): the traveler `/app/trips` resource now implements owned drafts through `TripDraftRequest`, `TripStopsRequest`, `TripPolicy` and `TripDraftService`. Settings and selections use parent-row transactions plus expected `input_revision`; stale writes return 409. Account defaults are copied at creation. The existing Explore controller/map module now binds persistence to an explicitly selected draft while keeping source-place discovery and transient preview separate. DELETE archives via existing soft deletes, with explicit restore. The missing destination/day-window and selection/order storage is supplied in one additive migration, verified in isolated storage and subsequently applied with the reviewed-catalog migration on explicit user request (2026-12-02). Later generation/version/activation routes below remain proposals. See [verified workflow and limits](PROGRESS.md).

GeoJSONSeq increment: [local source-catalog ingestion and APIs](OSM_GEOJSON_IMPORT.md) add `places`, `place_categories`, and `osm_import_logs` without modifying curated attraction/trip relationships. The migration is supplied but has not been applied to the live application database.

Current status (2026-12-01): **Phase 4 — Geographic Services implementation is delivered**, with final PHP 206/990 assertions, MySQL 16/131, Node 11, build/Blade/Pint and native geographic browser checks passing. Actual Nominatim/OSRM checks passed; real Overpass ingestion acceptance remains pending because bounded providers timed out (0 real POIs imported). Database verification retains the documented concurrent credential-drift exception. This request supersedes the older geography milestone numbering while preserving historical Tailwind Phase 4 results. See [geographic architecture/contracts](GEOGRAPHIC_SERVICES.md), [UI implementation](UI_IMPLEMENTATION.md) and [actual evidence](PHASE_4_GEOGRAPHIC_REPORT.md).

Historical baseline: Phases 2–3 were completed; the earlier Phase 4 Tailwind implementation passed automated checks with visual acceptance pending. Read [the initial audit](PHASE_1_AUDIT.md), [Phase 2](PHASE_2_DATABASE_FOUNDATIONS.md), [Phase 3](PHASE_3_ACCOUNTS.md), [Tailwind implementation and limits](PHASE_4_TAILWIND.md), [database plan](DATABASE_DESIGN.md), [algorithm design](ALGORITHMS.md), and [roadmap](DEVELOPMENT_PLAN.md). Later sections retain their original proposal context unless the geographic addendum explicitly implements them.

## 1. Decisions and requirement precedence

The 2026-12-01 geographic request adds Overpass ingestion, Nominatim, OSRM, Leaflet/local discovery, geographic catalog administration and minimal saved places. No itinerary generation, optimizer, scoring, schedule, budget or weather engine is included. Existing tables remain authoritative; source/protection metadata is additive. Public provider routes use session-authenticated web middleware and CSRF, while public local catalog routes remain available during provider outages.

The attached current request controls task scope and stack. `smart-itinerary-planner-blade-mysql.md` supplies the broad planning requirements; `design.md` supplies Nepal workflows, academic positioning, page inventory, and visual direction. Existing database documents are proposals, not proof of implementation or approval. Conflicts are resolved as the following reviewable recommendations:

| Conflict | Proposed resolution for approval |
|---|---|
| Older instructions create a repository/project | Skip: use this existing Laravel 12 application, packages, auth, migrations, and assets |
| Existing Bootstrap; design permits either CSS framework; current request requires Tailwind | Phase 4 implements Tailwind 4.3.5 through Vite and removes Bootstrap entirely. Server-rendered and JavaScript checks pass; native browser visual acceptance is pending |
| design.md names two primary algorithms and supporting Dijkstra; current request adds cosine/knapsack/NN/grouping | Retain Weighted Scoring and TSP with 2-opt as academic primary algorithms; implement the explicitly requested additional PHP routines as supporting calculations/selection procedures and document all of them honestly |
| design.md excludes AI/live weather; current request includes them | Treat weather and optional assistant as later scope extensions. Neither replaces the deterministic engine or blocks its operation |
| Normalized migration schema vs unimplemented 25-table consolidation | Prefer additive extensions of the existing schema. Leave the 25-table document unchanged as an alternative pending review; do not rewrite applied migrations or remove data |
| Older spec suggests Redis/OR-Tools/SPA-style folders | Reuse database queue/cache initially; native PHP algorithms only; Blade views with small JS modules. Redis only if measured demand warrants it; no OR-Tools |
| MySQL target; prior document claims MariaDB 10.4 | Phase 2 verified the configured server is MySQL 8.0.46 and exercised required DDL there. MariaDB compatibility is not certified by that run; no other server was installed |
| PDF library vs dependency restraint | Start with print/PDF-ready Blade output; native downloadable PDF requires a narrowly selected renderer in export phase. Browser print alone does not complete the PDF-download acceptance criterion |

Phase 2 follows the recommended additive schema direction. The original specifications remain untouched; weather, assistant, UI conversion and other implementation phases still require their own phase approval.

## 2. Architecture boundaries

Use a modular Laravel monolith. Browser pages use Blade and session-authenticated web routes. Same-origin map, reorder, polling, and assistant requests may return JSON through web middleware; a separate public API and Sanctum are unnecessary initially.

```mermaid
flowchart LR
    U[Traveler or administrator] --> UI[Blade views and small JS modules]
    UI --> H[Controllers and Form Requests]
    H --> P[Policies and role middleware]
    P --> S[Application services]
    S --> A[Pure PHP algorithms and feasibility validator]
    S --> E[Eloquent and transactions]
    E --> DB[(MySQL-compatible database)]
    S --> Q[Database queue and cache]
    Q --> J[Generation jobs]
    J --> S
    S --> I[Provider contracts and adapters]
    I --> X[OSRM, Nominatim, Open-Meteo, optional AI]
    UI --> M[Leaflet and attributed map tiles]
```

Responsibilities:

- Controllers authorize, invoke a use case, and return a view/redirect/JSON response.
- Form Requests validate field shape, bounds, conditional fields, and allowed references. Policies handle ownership and privileged operations; services enforce cross-record and planning invariants.
- Services own transactions, data loading, generation, cost estimation, version creation, and provider coordination.
- Algorithms accept typed immutable inputs/arrays, return deterministic results, and never query Eloquent or call providers.
- Provider adapters normalize units/status/source/freshness and validate responses. Only interchangeable external boundaries need interfaces; do not create generic repositories around Eloquent.
- Jobs run bounded generation work. Queue dispatch occurs after input commits. Persist a durable run ID/status; polling works without websockets.
- Blade contains presentation only. JS manages map display, forms, drag/drop and small asynchronous interactions; the server validates every edit.

Proposed folders are created only as the relevant phase needs them:

```text
app/Algorithms/{Recommendation,Budget,Routing,Scheduling}/
app/Data/                     Planning input/result objects
app/Services/                 Focused domain/application services
app/Integrations/{Routing,Geocoding,Weather,AI}/
app/Jobs/                     GenerateItinerary
app/Policies/                 Resource ownership and admin capabilities
app/Http/Requests/{Auth,Traveler,Admin}/
resources/views/{trips,itineraries,calendar,expenses,admin}/
resources/js/{maps,itinerary,calendar,assistant}.js
tests/{Feature,Unit,Integration}/
```

## 3. Modules, contracts, and reuse

| Module | Proposed service / contract | Persistence / reusable foundation |
|---|---|---|
| Identity (implemented in Phase 3) | ProfileService, AccountSecurityService; Auth Form Requests/controllers | User/UserPreference, weighted defaults, active transport choices, owner policies, password broker, session-hash protection, CLI promotion |
| Catalog/admin | DestinationService, AttractionService, OpeningHoursService | Existing destinations, categories/tags, schedules; Blade layouts and photos |
| Discovery | DiscoveryService, SavedPlaceService | Scoped catalog queries, saved_places, paginated filters |
| Trip setup | TripService, PlanningInputFactory | Existing Trip, user relation and preference schema |
| Recommendation | RecommendationService | Pure cosine/weighted scoring with explainable factor outputs |
| Budget | BudgetService, CostEstimationService | Minor-unit calculations; immutable estimate lines and actual records |
| Travel data | RoutingProvider, GeocodingProvider, TravelMatrixService | OSRM adapter/cache, curated graph and provenance |
| Generation | ItineraryGenerationService, FeasibilityValidator | Native algorithms, bounded repair, run lifecycle, transactional versions |
| Workspace | ItineraryEditingService, VersionService, CalendarService | Existing shells; new timeline/map/calendar and revision checks |
| Progress/replan | TripProgressService, ReplanningService, TrekkingService | Existing visit/disruption/stage schema; preserved history |
| Weather | WeatherProvider, WeatherAssessmentService | Open-Meteo snapshot/forecast; proposed alternatives with expiry |
| Assistant | PlanningAssistantService, optional AIProvider | Rule-based structured extraction and engine explanations; validated proposals |
| Export/reporting | ItineraryExportService, DataQualityService | Printable Blade, future PDF renderer, authorized aggregate reports |

## 4. Proposed HTTP contract

*Historical proposal; `routes/web.php` is authoritative.* Keep existing auth names and `/app` and `/admin` prefixes. The trip draft, generation and activation paths use Laravel named routes in Blade. Editing, expenses, progress, replanning and export are proposed.

| Route group | Behavior |
|---|---|
| `GET /destinations`, `/destinations/{destination}`, `/attractions/{attraction}` | Public curated discovery; active records only, pagination and bounded filters |
| `/app/trips` resource | Authenticated traveler-owned drafts and trip detail/edit/delete |
| `POST /app/trips/{trip}/itinerary-runs` | Validate and save the immutable input revision and idempotency key, then redirect to the run |
| `GET /app/trips/{trip}/itinerary-runs/{run}` | Owner-scoped status and diagnostics, with a JSON status response for polling |
| `GET /app/trips/{trip}/itineraries/{version}` | Owner-scoped saved days, stops, road route and estimate |
| `POST /app/trips/{trip}/itineraries/{version}/edits` | Clone and validate a proposed edit; preserve locks and mandatory stops |
| `POST /app/trips/{trip}/itineraries/{version}/activate` | Explicit acceptance with expected active-version/input revision |
| `/app/trips/{trip}/expenses`, `/progress`, `/replan`, `/export` | Separate validated capabilities using the same ownership boundary |
| `/admin/destinations`, `/attractions`, `/transport`, `/graph`, `/trekking`, `/occasions` | Admin role and policies; validated CRUD with deactivation for referenced records |

Never authorize a child ID solely because its parent URL is authorized: scope version/day/stop/run/expense to the requested trip. Current admins cannot enter the traveler dashboard; preserve that tested behavior. Admin management does not automatically grant access to travelers' private plans.

## 5. Generation, saving, and confirmation

*Original proposal. The implemented behaviour is in [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md).*

1. Validate complete generation input separately from incomplete draft storage. Resolve mandatory **destinations** to required day/region coverage and mandatory **attractions** to required visits; one is not a substitute for the other.
2. Snapshot trip input revision, preferences, catalog versions, local timezone, cost assumptions, and routing data. Filter inactive/excluded/unsupported candidates before scoring.
3. Reserve mandatory costs/time, score optional candidates, obtain a directed matrix, select/group/route/schedule, and run bounded repairs. See ALGORITHMS for exact constraints.
4. Validate the full result including endpoint travel, meals/rest, opening hours, party-size cost basis, and total budget. Return diagnostics if no feasible result exists.
5. Persist a draft version with source snapshots, estimates, diagnostics and algorithm version. A generation failure cannot replace an active plan.
6. Show the proposal/comparison. Activation requires user action, current ownership, unchanged expected revision, and a valid result. Lock the trip row inside a transaction; supersede the previous active version and activate the proposal atomically.
7. Preserve previous snapshots, completed progress, actual expenses, and locked commitments. Keep provider calls and CPU-intensive optimization outside database transactions.

Use explicit run states (`queued`, `running`, `succeeded`, `infeasible`, `failed`, `cancelled`) and proposed plan states (`draft`, `active`, `superseded`). Treat interrupted jobs and provider timeouts as recoverable states with bounded retries, never indefinite loading.

## 6. External providers and performance design

- Use Laravel's installed HTTP client with configured allowlisted base URLs, connect/overall timeouts, bounded retries, and validated response sizes. Do not accept arbitrary user-provided provider URLs.
- Cache geocoding, directed routing/matrices, and forecast results separately. Keys include coordinates, provider/profile, units, request date where relevant, and data/settings revision. TTLs and current provider quotas/terms must be verified during integration; no production guarantee is assumed here.
- Send Nominatim queries only on explicit submitted searches, with cache/rate control and required identification; no unbounded keystroke autocomplete against a public service. Reuse map pins/catalog coordinates when possible.
- OSRM road profile results cannot represent unsupported walking or trekking. Unreachable matrix entries stay unavailable, never zero. Haversine is proximity only. Road geometry comes only from a routing response; curated trekking uses sourced stages.
- Weather applies only within returned forecast coverage. Missing/stale weather does not imply good weather. Alternatives remain proposals; any cost/time changes pass the same validator.
- Optional AI sees minimum necessary structured data, never credentials. Its output is untrusted input to validation and policies; no direct persistence, arbitrary URLs, or database execution.
- Start with existing database cache/queue. Limit candidates, trip days, matrix cells, repair iterations, and runtime; batch matrices and avoid N+1 queries. Record actual runtime/query counts before changing infrastructure.
- Build read projections with constrained eager loading, pagination, and indexed predicates. No algorithm or external API call runs from a Blade loop.

## 7. UI/UX proposal

Preserve `design.md` palette: primary `#167C68`, deep green `#105B4D`, sky blue `#3187C8`, yellow `#F2C94C`, white surfaces, existing Inter font, and the credited Nepal photos. Retain editorial discovery and a calm traveler dashboard. Use compact data forms/tables for administration.

Tailwind conversion now covers all existing screens, with CSS-first theme tokens, reusable component styles, one brand component and a shared workspace layout. Bootstrap CSS/JS, dependency and layout classes are removed. Vanilla JS provides responsive menu state, Escape/outside/link closing and focus restoration. CSRF, labels, notices, password controls and reduced-motion rules are retained. Route-aware active links replace the hardcoded Dashboard state. Browser visual acceptance is still required; source/DOM tests do not certify appearance or horizontal overflow.

Desktop itinerary workspace: trip summary/action bar; day selector/timeline alongside map; budget/feasibility panel. Mobile: stacked agenda with map/calendar toggles and reachable actions. Drag/drop has keyboard/button move alternatives. Reordering shows validation/conflict feedback and a confirm/save action. Use empty, loading, infeasible, provider-unavailable, stale, and conflict states. Costs show estimate/source and per-person/group basis. Maps include attribution and distinguish planned stops from suggestions.

Validate at 320, 375, 390, 430, 768, 1024, 1280, 1440, and 1920 CSS pixels when implementing. Current visual conformance has not been certified.

## 8. Data-flow diagram: Level 0 (context)

```mermaid
flowchart LR
    T[Traveler] -->|Preferences, trip constraints, edits, progress, acceptance| S((Smart Trip Planner))
    S -->|Rankings, proposed plans, routes, costs, explanations, exports| T
    A[Administrator] -->|Curated places, hours, rates, graph and stages| S
    S -->|Validation, data-quality and usage reports| A
    S -->|Coordinates, place query, forecast query, optional structured prompt| P[External providers]
    P -->|Supported routing, geocoding, forecast or assistant response| S
```

## 9. Data-flow diagram: Level 1

```mermaid
flowchart TD
    T[Traveler] --> P1((1 Account and preferences))
    P1 <--> D1[(Accounts and defaults)]
    A[Administrator] --> P2((2 Catalog and reference maintenance))
    P2 <--> D2[(Places, schedules, rates, graph, stages)]
    T --> P3((3 Trip input and discovery))
    D1 --> P3
    D2 --> P3
    P3 <--> D3[(Trips and selections)]
    P3 --> P4((4 Generation and validation))
    D2 --> P4
    D3 --> P4
    P4 <--> X[Routing and forecast providers]
    P4 --> D4[(Runs and draft itinerary versions)]
    D4 --> P5((5 Review, edit and confirm))
    T -->|Edit or accept| P5
    P5 -->|Validated new snapshot or atomic activation| D4
    P5 -->|Plan, calendar, map and explanations| T
    T --> P6((6 Progress, expenses and replanning))
    P6 <--> D5[(Visits, disruptions and actual expenses)]
    D4 --> P6
    P6 -->|Remaining constraints| P4
    D4 --> P7((7 Export and reporting))
    D5 --> P7
    P7 --> T
    P7 --> A
    T --> P8((8 Optional planning assistant))
    P8 <--> AI[Optional AI provider]
    P8 -->|Validated proposed input| P3
    P8 -->|Suggestion requiring review| T
```

These are proposed process/data boundaries, not claims that these modules exist. Core deterministic planning has no dependency on process 8.

## 10. Security, observability, and approval boundary

Retain session/CSRF protection, hashed passwords, escaped Blade output, throttles and inactive-account checks. Phase 3 implements UserPolicy and TripPolicy for current self-account and owned-trip capabilities; future resources need their own policies before exposure. Email changes require the current password, rechecked against a locked account row. Password changes keep the current session, rotate remember tokens, revoke other database sessions, and clear pending reset tokens. Password resets revoke all existing database sessions. Protected workspace routes use Laravel auth.session, and login/registration initialize its password-hash evidence immediately. See the Phase 3 report for exact boundaries and tests. Validate uploads if introduced; use safe text for future map popups. Redact secrets and personal data from logs.

Production requires debug disabled, verified mail, HTTPS/cookies, least-privilege DB credentials, backups/restoration, workers and scheduler supervision, provider policy review, and measured smoke tests. These are later deployment tasks, not modifications made in Phase 1.

Phase 4 changes presentation/build files only; Phase 2/3 persistence and account capabilities are retained. Computer Use stopped browser inspection because it could not verify the current browser URL, so the required responsive visual checks remain pending. Phase 5 has not started and must not be treated as authorized or Phase 4 as fully accepted on the strength of automated checks alone.
