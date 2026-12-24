# Itinerary workflow and route-optimization change brief

## Purpose

This document describes the itinerary changes to investigate and implement. It is a product and engineering brief for generating a later Claude prompt; it is not an instruction to copy Wanderlog, replace the existing planning engine, or add unrelated booking, collaboration, reviews, or AI features.

The primary reference is `D:\Downloads from C\Downloads\Wanderlog Inspo.docx`. It is used as a workflow and presentation reference only. The current Smart Trip Planner remains the source of truth for its database, routes, planning rules, algorithms, and Nepal-specific assumptions.

## Desired itinerary workflow

The itinerary should feel like a practical, editable trip workspace:

1. A traveller creates a trip with destinations, dates, start and end locations, daily time windows, budget, party details, interests, pace, rest days, and transport mode.
2. The traveller adds places from Explore or Saved choices. Places must retain a clear saved order and a clear status: saved, scheduled, excluded, removed, visited, or not placeable.
3. The generated itinerary shows a day-by-day plan with an ordered sequence of places, day-specific color coding, travel between places, arrival and departure times, visit duration, route distance, travel duration, transport cost, and known limitations.
4. The traveller can reorder places, move a place to another day, remove optional places, add a new place, change a day start, and eventually set an explicit place start/end time. Every edit must be revalidated before it becomes a saved proposal.
5. The traveller can request “Optimize this day” or optimize the selected route. The result must show what changed and why, and must not silently violate opening hours, locked times, start/end locations, mandatory places, daily limits, budget, or travel evidence.
6. The workspace should resemble the useful parts of the reference: compact trip/day navigation, a readable agenda/timeline, travel rows between stops, a synchronized map, day colors, summary facts, and clear edit/validation feedback on mobile and desktop.

## What already exists

- Trip creation, destination/start/end capture, dates, day windows, budget, transport mode, preferences, rest days, generation runs, saved proposals, activation, revision checks, and automatic Saved choices sync are implemented.
- The itinerary workspace already has a day rail, ordered cards, map pins, route rows, day facts, drag/reorder, remove, add-from-Explore, start-of-day editing, and “Optimize this day”.
- Road routing uses OSRM for supported driving/walking profiles. Other transport modes use explicit straight-line estimates, distance factors, average speeds, and fare rules; these must be visibly labeled as estimates.
- Saved itinerary legs currently may have no stored geometry. The map can therefore fall back to a live dashed preview when a provider responds.
- The UI/reference pass intentionally did not add booking, reviews, collaboration, or an AI planner.

## Confirmed gaps and product issues to address

These are documented gaps or incomplete behaviors, not assumptions:

### Itinerary editing and explanation

- Add a clear per-place time editing model. The workspace displays arrival, leave, and visit duration, but the current functional work still lacks a complete user-facing explicit place end-time workflow. Define whether a user locks start and end, start and duration, or either option.
- Show optimization before/after information: previous order, new order, travel minutes, distance, cost, accepted swaps, and any unchanged reason. Do not show “optimized” without measurable evidence.
- Make route, duration, distance, and cost basis unambiguous. Distinguish road/provider values, estimated values, straight-line proximity, walking/path values, and unpriced legs.
- Make unscheduled places visible with the exact reason they were not placed, especially must-visit places. Do not silently drop a saved choice during regeneration or sync.
- Give edits a clear draft/proposal state. Reordering locally should not look persisted until the server validates and saves a new version.
- Keep progress, locked times, manually removed places, and active-version history intact when a new proposal is generated or activated.
- Improve conflict and provider-unavailable states so the user knows whether to retry, edit, or keep the existing itinerary.

### Route and calculation behavior

- Investigate why route order, distance, duration, or cost now appears miscalculated against the known-good behavior in earlier commits. Compare a known-good fixture and real example against the current branch before changing formulas.
- Ensure the same ordered locations are used for every calculation: origin, scheduled stops, intermediate journey/via points, and endpoint/return location. No layer should calculate a route from a different point list than the one displayed.
- Ensure a route’s initial and optimized totals include the same endpoints and the same directed legs. Never compare an origin-to-stops value against an origin-to-stops-to-end value.
- Keep road distance in meters, duration in seconds, visit duration in whole seconds, and cost in integer minor units. Convert only at the presentation boundary.
- Keep directed matrix cells directed. A-to-B can differ from B-to-A; null is unreachable, while a missing cell is unknown. Neither must become zero.
- Do not use Haversine distance as road distance. Haversine is valid for proximity, clustering, replacement radius, and estimate construction only when the selected transport mode explicitly permits an estimate.
- Do not optimize for time while claiming to optimize expense. Define the objective explicitly: primary shortest travel time, shortest distance, lowest transport cost, or a constrained multi-objective score. Budget feasibility must remain a hard constraint.
- Verify that the final displayed route metrics come from the accepted timeline/matrix, not from a preliminary route that was later reordered or repaired.
- Ensure long journeys, travel days, via/hub stops, meal pauses, split legs, and fare allocation are counted once. A split journey must not double-count distance, time, or fare.
- Ensure estimates and provider results cannot be mixed silently in one total. The itinerary should report when a route was estimated, partially priced, or unavailable.

## Algorithm contracts that must be preserved

`docs/ALGORITHMS.md` is the core algorithm reference. Changes should wire the existing algorithms correctly, not replace them with opaque heuristics:

| Algorithm | Required responsibility in the itinerary |
|---|---|
| Preference scoring / `AttractionRanker` | Rank eligible places with explainable reasons. It must not perform routing or schedule validation. |
| `Knapsack` | Select optional places under known budget/utility constraints. It is not a substitute for final travel-cost validation. |
| `GeographicClusterer` | Group places into candidate days using proximity and directed travel capacity. It is a heuristic and does not certify opening hours or a final timetable. |
| `NearestNeighbor` | Produce a complete initial order where possible, using directed matrix cells, endpoints, anchors, objective, and bounded backtracking. Incomplete output must remain explicitly incomplete. |
| `TwoOpt` | Improve an existing order by reversing segments, recomputing all directed edges, preserving endpoints/anchors, and accepting only a measurable improvement that passes the feasibility callback. |
| `ScheduleOptimizer` | Construct and independently validate the dated timeline. It is authoritative for chronology, travel, opening hours, locks, breaks, walking/travel limits, destination coverage, duplicates, and final cost status. |
| `Haversine` | Support geographic proximity and explicit estimate calculations only; never present it as verified road routing. |

Important implementation distinction:

- The standalone `RouteOptimizationService` is the geographic route-preview path. It builds a matrix, applies `NearestNeighbor`, then `TwoOpt`, and currently uses a feasibility callback that always returns true. It must not be treated as the full itinerary planner.
- Generated itineraries use `SegmentTravelMatrix`, `SegmentSchedule`, `NearestNeighbor`/route proposal logic, `TwoOpt`, and `ScheduleOptimizer`. `SegmentSchedule::improve()` passes a schedule-feasibility callback, so this is the main path to debug for itinerary miscalculations.
- Manual edits are revalidated through `ItineraryGenerationRuns`, `SegmentTravelMatrix`, and `ScheduleOptimizer`; a UI-only fix is insufficient.

## Areas and files to inspect or change

### Core planning and routing

- `app/Services/Planning/ItineraryGenerator.php`
  - Verify the order of skeleton creation, candidate selection, segment matrices, scheduling, free-time insertion, final matrix construction, and final validation.
  - Confirm the matrix/evidence used for final totals is the evidence used by the accepted timeline.
- `app/Services/Planning/SegmentTravelMatrix.php`
  - Audit batching, matrix merging, dated fares, estimated fallback, via-point filtering, split-leg handling, and `used()` evidence extraction.
- `app/Services/Planning/SegmentSchedule.php`
  - Audit insertion cost, route improvement, budget acceptance, balancing, replacement, and whether every accepted order has a fresh schedule result.
- `app/Algorithms/NearestNeighbor.php`
  - Test origin/endpoint inclusion, empty-stop routes, directed edges, anchors, unreachable cells, and attempt-limit diagnostics.
- `app/Algorithms/TwoOpt.php`
  - Test every reversal’s directed edge cost, endpoints, anchors, feasibility callback, objective units, and no-op/unsupported incumbent behavior.
- `app/Algorithms/ScheduleOptimizer.php`
  - Treat `validate()` as the final authority. Audit rounding, event chronology, waits, opening windows, locks, endpoints, budget, unknown evidence, and cross-day continuity.
- `app/Services/Planning/TripSkeleton.php` and `app/Services/Planning/JourneyLegs.php`
  - Audit destination transfers, travel-day splitting, via/hub points, meal pauses, average-speed caps, and fare allocation.
- `app/Services/Planning/ItineraryRoadFares.php`, `PlanningSnapshotFactory`, and `DirectedTravelMatrix`
  - Audit provider/estimate provenance, cost basis, currencies, null handling, date-effective fare lookup, and same-location behavior.
- `app/Services/Geographic/RouteOptimizationService.php`, `RoutePreviewService.php`, `RoutingService.php`, and `DistanceMatrixService.php`
  - Keep route-preview behavior separate from itinerary generation while making units, endpoint totals, profile mapping, provider errors, and geometry semantics consistent.

### Persistence and API workflow

- `app/Services/Planning/ItineraryGenerationRuns.php`
  - Confirm generate, edit, optimize-day, sync, activation, revision, stale-tab, cancellation, and provider-failure behavior all create or preserve the correct version.
- `app/Services/Planning/ItineraryProposalWriter.php`
  - Verify that the stored days, stops, route segments, diagnostics, optimization summary, locks, source evidence, and estimate flags match the accepted proposal.
- `app/Http/Controllers/Traveler/ItineraryController.php`, `TripController.php`, and relevant Form Requests
  - Validate all order, timing, day, endpoint, and optimize inputs server-side.
- Relevant models/migrations for `itinerary_versions`, `itinerary_days`, `itinerary_stops`, `itinerary_route_segments`, trip preferences, and generation runs
  - Verify no stale or duplicated route segment is shown after a new version is saved.

### Itinerary presentation and interaction

- `resources/views/traveler/trips/itinerary-workspace.blade.php`, `itinerary.blade.php`, `itinerary-calendar.blade.php`, and `itinerary-print.blade.php`
  - Make the agenda, travel rows, day summaries, map legend, unavailable/estimated states, optimization result, and time controls consistent.
- `resources/js/maps/itinerary-editor.js`, `itinerary-workspace.js`, `itinerary-roads.js`, and `itinerary-sync.js`
  - Verify selected-day state, map/card synchronization, reorder payloads, optimize payloads, stale responses, loading states, and post-save refresh.
- `resources/css/itinerary.css`, `trips.css`, and related workspace styles
  - Preserve the reference-inspired desktop split workspace and mobile Plan/Map flow without hiding important validation or cost information.

## Required regression tests

Add or strengthen tests before accepting a route change:

1. A small directed matrix where the shortest route differs from the shortest straight-line route.
2. A case where greedy nearest-neighbor initially strands a stop but bounded backtracking finds a complete route.
3. A TwoOpt case where reversing a segment changes internal directed edges and the final endpoint leg.
4. A TwoOpt case where a shorter route is rejected because it violates opening hours, a locked time, a mandatory anchor, or the daily time window.
5. A route with an explicit return endpoint and a route with an intentionally open endpoint; compare initial and optimized totals with identical endpoint rules.
6. A route with one unreachable matrix cell and one unknown/missing cell; confirm distinct diagnostics and no zero-distance fallback.
7. Driving/road, walking/path, and estimated transport fixtures; verify units, labels, geometry behavior, and cost basis.
8. A long journey split across days with a via/hub and meal pause; verify no double-counted time, distance, or fare.
9. Reordering, optimizing, adding, removing, changing visit duration, changing day start, and setting a locked place time; confirm a saved proposal is independently validated by `ScheduleOptimizer`.
10. Regeneration and Saved choices sync; confirm manually removed places do not return silently and unplaced places retain an explanation.
11. UI/API tests for optimization before/after values, selected day/map synchronization, stale revision conflicts, provider failure, estimate warnings, and mobile layout behavior.
12. Compare the same fixture against the last known-good commit and record exactly which number changed: order, meters, seconds, fare, schedule time, or display conversion.

## Acceptance criteria

- The generated itinerary is a complete, understandable timeline rather than only a list of places.
- Every scheduled travel leg has a traceable from/to pair, source, profile, distance, duration, pricing status, and date where applicable.
- The route order is reproducible for the same frozen input, matrix, algorithm revision, and limits.
- “Optimize” produces a strictly better selected objective or clearly reports that no feasible improvement was found.
- A route cannot become shorter by dropping an endpoint, ignoring a visit, reversing a directed edge incorrectly, or replacing a missing leg with zero.
- The final proposal passes independent schedule validation before it is persisted.
- User edits preserve mandatory places, locks, progress, manual removals, revision safety, and version history.
- The UI shows the difference between saved road geometry, live preview geometry, estimated legs, and unavailable legs.
- The reference-inspired layout remains useful at desktop and mobile widths, but functionality and calculation correctness take priority over visual imitation.

## Scope for this itinerary phase

Focus on itinerary generation, route calculation, schedule correctness, editable itinerary workflow, map synchronization, and itinerary presentation. Defer booking, reviews, collaboration, AI-generated plans, weather-based replanning, and full expense/accounting features unless a change is required to make an itinerary total or state truthful.
