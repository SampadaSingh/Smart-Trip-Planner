# Requirements traceability — current nine-phase plan

Baseline: supplied SRD v1.0 (`FR-*`, `AT-*`) and `map.docx` (`M-*`). **Implemented** means the core path exists; **partial** means some behavior, data or verification is absent. Each status cell records implementation and available verification; where it names no passing test, the integrated behavior remains unverified. Historical milestone numbers in `DEVELOPMENT_PLAN.md` differ from the current phases. Focused tests are not live provider or browser certification. **Project scope correction:** Dijkstra's algorithm is not used by this project. Native Dijkstra was a historical SRD-algorithm suggestion, not a project requirement, and OSRM remains the production road-routing service. Phase 3 seed verification: 22 focused transport/reference tests / 209 assertions and 429 full-suite PHP tests / 2,801 assertions. The DoTM extension adds 24 focused DoTM/itinerary/cost tests / 438 assertions; final full PHP suite 433 tests / 2,831 assertions; see `PROGRESS.md`. Phase 2 results remain in its progress entry.

The 2026-12-04 transport/scheduling slice passed 41 focused PHP tests / 589 assertions, 437 full PHP tests / 2,896 assertions and 32 JavaScript tests. Browser acceptance remains unverified because Computer Use could not verify Chrome's URL.

| ID | Requirement | Code / component | Status and verification | Next |
| --- | --- | --- | --- | --- |
| FR-001 | Account authentication | Breeze, `routes/auth.php` | Implemented; auth feature tests exist | 9 |
| FR-002 | Profile/defaults | `Traveler/ProfileController`, `ProfileService` | Implemented core; live mail unverified | 9 |
| FR-003 | Destination discovery | `GeographicController`, catalog service | Partial; live coverage varies | 4 |
| FR-004 | Attraction search/filter | Explore Blade, `discovery.js`, search API | Partial; focused geographic tests, browser pending | 4 |
| FR-005 | Place details | Place page/API, map-side card | Partial; live viewport check pending | 4 |
| FR-006 | Map exploration | `markers.js`, Leaflet manager | Partial; marker/list tests, live sync pending | 4 |
| FR-007 | Save candidates | `saved_places`, `TripDraftService::stops` | Partial; revision/order tested, whole flow pending | 4 |
| FR-008 | Create trip | `TripController`, `TripDraftRequest`, `TripDraftService`, trip form, `trip-locations.js` | Implemented draft path; Phase 2 simplified form, initial destination row, searched hidden coordinates, incomplete draft support and setup feedback. Verified by focused feature and location JavaScript tests; live geocoder/browser unverified | 8 |
| FR-009 | Trip constraints | Trip form, `ItineraryInput` | Partial; dates, budget, interests, pace, daily hours and one UI mode save and reopen; focused draft/generation tests pass. Fixed activities, unsupported modes and live planning unverified | 5, 7 |
| FR-010 | Preference ranking | `PreferenceScorer`, `ItineraryGenerator` | Partial; feature test verifies saved interest changes alter top ranking and pace caps daily visits (3/5/8); formula differs from full SAW and live trip result unverified | 6 |
| FR-011 | Mode-aware routes and prices | `TransportMode`, `TransportRate`, `TransportRouteFare`, `RoadTransportModeSeeder`, `PlanningSnapshotFactory`, `ItineraryRoadFares`, DoTM importer/matcher | Partial; five modes have distinct price bases. Driving uses OSRM. Walking/bicycle/motorcycle/bus use labelled configurable distance/time estimates, tested with mode-specific matrix cases and a saved walking proposal; no path geometry or bus service evidence. DoTM has 280 pending rows, none current/confirmed. Per-passenger/vehicle and scope rules tested | Later provider evidence |
| FR-012 | Multi-day generation | `ItineraryInput`, queued job, generator/scheduler | Partial; fixture success tested; trip 3 lacks reviewed catalog | 6, 8 |
| FR-013 | Day timeline | `ScheduleOptimizer`, `ItineraryGenerationRuns`, itinerary workspace Blade/writer | Partial; sequential arrival/departure and daily bounds proven in direct test; sidebar now shows visit, travel, mode, basis and daily totals. Duration/day-start edit feature test passes; full live browser acceptance pending | 8, 9 |
| FR-014 | Day map | `itinerary-workspace.js`, `itinerary-roads.js` | Partial; numbered map exists, browser acceptance pending | 4, 9 |
| FR-015 | Trip overview | `traveler/trips/show.blade.php` | Partial; settings and generation status exist; full cost depends on version | 8 |
| FR-016 | Manual editing | `itinerary-editor.js`, `ItineraryGenerationRuns::edit` | Partial; reorder, cross-day move, optional remove, lock, bounded visit duration and later day start tested. Per-leg mode and activity status edits absent | Later approval |
| FR-017 | Edit validation | `ScheduleOptimizer::validate`, edit service | Partial; focused constraint tests | 7, 9 |
| FR-018 | Replanning | Generation runs, scheduler | Partial; city and intercity disruption replanning with before/after confirmation (`ItineraryReplanning`, `ItineraryReplanningTest`); demo mode and trek replanning absent | 7 |
| FR-019 | Preview/approval | Inactive versions, activation | Partial; explicit activation exists, no full before/after diff | 7 |
| FR-020 | Activity status | `VisitProgress`, itinerary workspace | Implemented core: start, done, skip, undo on the active itinerary; feature tests | 9 |
| FR-021 | Actual time | `VisitProgress`, `visit_records` | Implemented core: actual arrival and leaving times; feature tests | 9 |
| FR-022 | Estimated budget | `TransportCostEstimator`, dated rates, `transport_route_fares`, visit fees, scheduler, `expense_estimates` | Partial; per-passenger/vehicle fuel, base/minimum, mode estimates and missing data tested. DoTM matching exists but no finder row is confirmed and estimated bus legs cannot claim official fares. Driving and qualifying distance-estimate legs can enter proposals; rentals, timetable fares, meals/lodging remain | Later evidence |
| FR-023 | Actual expenses | `ExpenseController`, expense workspace | Implemented core; feature tests exist | 9 |
| FR-024 | Calendar | `ItineraryController::calendar`, `itinerary-calendar` view | Implemented; feature test | 9 |
| FR-025 | Persistence | Trip/version tables, revisioned services | Partial; reload/ownership tests, full journey pending | 8, 9 |
| FR-026 | Duplicate trip | `TripDraftService::duplicate`, My Trips actions menu | Implemented; copies settings and places into a draft; feature tested | — |
| FR-027 | Print/export | `ItineraryController::print` | Implemented through browser print to PDF; no server-made PDF | 9 |
| FR-028 | Admin place management | Geographic admin/governance controllers | Partial; CRUD/review tested, live catalog sparse | 9 |
| FR-029 | Import | OSM/Wikidata import services/jobs | Partial; isolated tests, live completeness unverified | 9 |
| FR-030 | Provenance | Place provenance/quality tables/models | Partial; UI completeness to verify | 9 |
| FR-031 | Read-only sharing/tripmates | No participant authorization workflow found | Deferred P2; owner-only trip policy | Later approval |
| FR-032 | Suggestions/voting | No workflow found | Deferred P2 | Later approval |
| FR-033 | Notifications | No workflow found | Deferred P2 | Later approval |

## Map reference

| ID | Expected behavior | Current component and evidence | Status / next |
| --- | --- | --- | --- |
| M1 | Trip → itinerary → map | Trip/generation/workspace views; fixture generation test | Partial; 6, 8 |
| M2 | Ordered cards, drag/cross-day, visited fade | Editor/Blade/CSS and edit tests | Partial; visited action added, browser check of fade done, 9 |
| M3 | List focus and concise same-page details | `discovery.js`, `markers.js`, map-side card | Partial; browser check, 4 |
| M4 | Day colors and numbered cards/markers | Itinerary workspace Blade/JS | Partial; browser check, 4 |
| M5 | Add/remove recommended places | Explore selected stops and Add to date | Partial; integrated flow, 4/8 |
| M6 | Split list/map examples | Seven embedded reference images | Guidance only; booking/AI/reviews in samples are outside core SRD |

AT-001–003 have focused draft/scoring coverage. **AT-004 is not applicable: Dijkstra is not used in this project.** OSRM supplies production road routing and geometry. AT-005–007 have ordering/scheduling tests. AT-008–016 still require the integrated browser, replanning, provider and mobile checks in the roadmap; Phase 2 does not claim them complete.
