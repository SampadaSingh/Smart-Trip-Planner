# Algorithm design — actual runtime and gaps

This is an implementation ledger for the current application. `ALGORITHMS.md` remains the detailed standalone algorithm contract and historical test evidence; this file identifies what is wired into itinerary generation. Source baseline: supplied SRD §§7–10 and AT-003–007. Do not equate an algorithm class or migration with runtime use.

## Execution path (implemented)

`TripController`/`TripDraftService` store trip fields, interests and ordered choices. `ItineraryController::store` calls `ItineraryGenerationRuns`, which captures a revisioned input snapshot through `ItineraryInput` and dispatches `GenerateItinerary` to the dedicated database `itineraries` queue. A running worker calls `ItineraryGenerator::generate`; successful results go through `ItineraryProposalWriter` as an inactive version. The user explicitly activates a version. Without a worker the run remains queued. Missing required catalog evidence yields an infeasible run and no version.

`ItineraryInput` checks one configured supported road mode, budget, coordinates, timezone, 14-day cap, daily windows and destination coverage. It takes explicit trip choices plus bounded `verified`/`published` automatic candidates per destination (up to 60 overall, matrix bound 20). It captures reviewed hours, visit duration, cost, tags, rates and warnings. **Data readiness is a hard gate**, not an algorithm failure; trip 3 had no eligible Bhaktapur/Dhulikhel candidates at audit time.

| Step | Current implementation | Input, calculation and output | Limit / gap |
| --- | --- | --- | --- |
| Preference ranking | `PreferenceScorer` called by `ItineraryInput` and `ItineraryGenerator` | Weighted cosine similarity of user/place tag vectors; fixed blend weights: interest .30, priority .15, quality .15, budget .15, convenience .10, pace .10, environment .05. Missing factors are removed and remaining weights renormalized. Produces score, coverage, contributions and reasons. | Revision is `weighted-cosine-v1`. `scoreInput` currently supplies priority, quality, budget, sometimes environment; convenience and pace are absent. Budget factor is `1 - min(1, cost / budget)` rather than population normalization. Criterion weights are not user-configurable. Thus this is weighted scoring, **not full SRD SAW**. Empty interests cause interest factor omission. |
| Candidate selection | `Knapsack` | Ranked utility and known admission cost under party budget, with mandatory reservations. Selected/omitted IDs and diagnostic. | Selection budget is provisional; full road fares are validated later. No guarantee all selected places fit. |
| Road matrix | `PlanningSnapshotFactory`, `DistanceMatrixService`, `ItineraryRoadFares` | OSRM `/table/v1/driving` directed road seconds/meters; dated reviewed fares. `RoutingService` requests `/route/v1/driving` geometry for previews. | Only actual configured profile is `driving`; no transit timetable, cycle or walking matrix. Unknown/unreachable legs remain unavailable. Provider availability/road correctness is external. |
| Day grouping | `GeographicClusterer` | Assigns selected visits to dated groups subject to destination opportunity and approximate capacity. | Bounded heuristic; does not certify time windows. |
| Initial order | `NearestNeighbor` | Directed cost from origin through visits to optional endpoint, with bounded backtracking. | Max 12 stops / 2,000 attempts by default; no global optimality guarantee. |
| Schedule | `ScheduleOptimizer` | Builds travel, visit, wait and break events in trip timezone. Checks arrival/departure, duration, reviewed opening windows, locks, daily windows, destination coverage, known/unknown fares and budget; bounded repairs may move or drop optional visits. Returns timeline or reasons/omissions. | Maximal schedules depend on reviewed attributes and supported matrix. Unknowns remain unknown. |
| Improvement | `TwoOpt` in `ItineraryGenerator::improveAndValidate` | Bounded reversal search on each day's directed route; callback accepts only exact feasible schedules; independent validator checks final timeline. | Default call uses 2 passes/12 moves; local optimum only. |
| Persistence | `ItineraryProposalWriter` | Version, days, ordered stops, route leg estimates and expense estimates, with diagnostics. | Saved road geometry may be absent; UI fetches a current preview. |

## Dijkstra status

The schema has `graph_nodes`/`graph_edges`, but there is no `Dijkstra` class, invocation, or shortest-path test in `app/Algorithms`, `app/Services/Planning` or `tests/Unit` at this audit. Production shortest road path is provided by OSRM, whose internal route algorithm must not be represented as native PHP Dijkstra. The SRD explicitly allows a small native PHP graph demonstration and separately requires honesty about whether it participates in production. Phase 5 must determine a real graph dataset, edge weights and role before integrating Dijkstra; a toy unit test alone will not satisfy the user's production-participation requirement. Avoid replacing OSRM road geometry with a sparse local graph or adding a duplicate route planner.

## Editing and recalculation status

Manual add/reorder/move/remove/lock actions call `ItineraryGenerationRuns` and reschedule/validate a proposal. The active version is retained until explicit activation. This is a full proposal validation path, not yet the SRD's affected-segment-only delay/skip replanning. Transport and daily-hour changes update trip input/revision; no targeted downstream replan/preview was identified. Phase 6 must preserve completed/locked events and show before/after effects.

## Required validation before claiming alignment

AT-003 controlled interest/criterion weights and missing data; AT-004 known graph path and actual production role; AT-005 fixed stop ordering; AT-006–007 multi-day time/opening feasibility; AT-009–012 add/skip/delay/lock preview; mode-specific route matrix and real catalog fixture. The focused existing itinerary tests exercise many isolated contracts but do not establish a successful live trip 3 generation.
