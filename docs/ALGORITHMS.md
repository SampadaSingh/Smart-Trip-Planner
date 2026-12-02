# Native PHP algorithm and scheduling design

Design updated: **2026-12-02 (Asia/Kathmandu)**. The user-selected planning engine consists of exactly six core algorithm classes: `PreferenceScorer`, `Knapsack`, `GeographicClusterer`, `NearestNeighbor`, `TwoOpt` and `ScheduleOptimizer`.

Implementation status: these six classes remain planned; this documentation change does not implement them. **Native PHP Haversine already exists** as a supporting geographic utility. `NearbyPlacesService` uses it after a bounded database prefilter. OSRM supplies actual road routes and directed matrices; those adapters do not implement the planning algorithms. See [geographic contracts](GEOGRAPHIC_SERVICES.md), [current progress](PROGRESS.md) and [historical geographic checks](PHASE_4_GEOGRAPHIC_REPORT.md).

## 1. Classification and contracts

Use this exact core file structure when the algorithm implementation step is requested:

```text
app/Algorithms/
    PreferenceScorer.php
    Knapsack.php
    GeographicClusterer.php
    NearestNeighbor.php
    TwoOpt.php
    ScheduleOptimizer.php
```

The 2026-12-02 user selection controls the next implementation and supersedes conflicting class names or mandatory graph-algorithm scope in older plans. Weighted scoring belongs in `PreferenceScorer`; 0/1 budget selection belongs in `Knapsack`; schedule construction, bounded repairs and final temporal/cost validation belong in `ScheduleOptimizer`. Do not create parallel `WeightedPreferenceScorer`, `KnapsackSelector`, `ScheduleBuilder` or `FeasibilityValidator` algorithm classes. DTOs and application/provider services may support the six classes without duplicating their responsibility.

Cosine similarity may be an internal interest factor of `PreferenceScorer`, not an additional standalone algorithm class. Existing Haversine remains a reusable utility. Dijkstra and curated-graph shortest-path implementation are deferred outside this six-class scope; older Dijkstra descriptions are historical proposals, not requirements for this step. No existing schema or working geographic behavior is removed by this decision.

| Planned core PHP class | Input | Output / boundary |
|---|---|---|
| `PreferenceScorer` | Eligible candidates, interest vectors, normalized factors and factor weights | Stable scores/ranking, matched interests, factor contributions and missing-evidence reasons |
| `Knapsack` | Optional IDs, integer minor-unit cost and integer utility, remaining capacity | Selected IDs/value/cost with deterministic tie-breaking |
| `GeographicClusterer` | Places, required regions, daily capacities, proximity/matrix | Proposed day groups; not a feasibility certificate |
| `NearestNeighbor` | Directed cost matrix, start/end, allowed stops/locks | Reachable initial visiting order or explicit failure |
| `TwoOpt` | Initial route and directed matrix; feasible-move callback | Non-worsening route, costs, swaps and stop reason |
| `ScheduleOptimizer` | Day windows, route legs, visits, hours, breaks, costs and hard constraints | Dated timetable, bounded repairs and a separately callable final validation result with structured violations |

Pure classes have no Eloquent/HTTP access and no hidden clock. Inputs carry source snapshots and explicit current/simulated time. Sort ties by stable IDs; preserve the same result for identical inputs, configuration and provider snapshots. Floating point is suitable for similarity/geography, with explicit tolerance; costs and budgets use integer minor units.

## 2. PreferenceScorer.php - personalized weighted scoring

### 2.1 Internal interest matching

Build a common ordered interest-tag vocabulary. User vector weights come from explicit trip choices, then copied defaults; attraction vector values come from curated tags (binary initially, weighted only where sourced). Do not train a machine-learning model or infer sensitive traits.

`cos(u,a) = sum(u[i]*a[i]) / (sqrt(sum(u[i]^2))*sqrt(sum(a[i]^2)))`.

Return zero similarity and an explicit reason when either norm is zero. No interests means a documented neutral interest factor or factor omission with weight renormalization, not a claim of a personalized match. Validate vector dimensions and finite/nonnegative values, clamp only floating-point drift near bounds, and return matched tag contributions for explanation. Complexity O(k) per candidate, O(nk) for n candidates/k tags.

Before scoring, remove inactive, excluded, out-of-region, unsupported, and definitely infeasible candidates. A high score cannot override a hard constraint. Mandatory attractions remain a required set even when their preference score is low.

### 2.2 Weighted factors and explanations

Suggested versioned default weights from `design.md`: interest .30, user priority .15, sourced quality .15, budget .15, convenience .10, pace .10, verified environment/season .05. User importance controls map to nonnegative weights and normalize to sum 1. Reject an explicitly all-zero custom profile or apply an explained default.

For candidate a, `score(a) = sum(w[i] * x[a,i])`, where factors are in [0,1]. Interest uses cosine; preferred-place priority is a factor, but mandatory visitation is a separate constraint. Quality uses its documented source scale, not invented star ratings. Cost and travel suitability are decreasing bounded functions with explicit reference caps; duration suitability compares to user pace/daily capacity. Missing factors are omitted and available weights renormalized **per candidate**, with coverage shown so scores with different evidence are transparent. If no factors remain, return unscored and use a documented stable fallback rather than fabricate confidence.

Do not count cosine once as a separate overall score and again as another full ranking. Persist the formula/config revision, raw factors, normalization caps, missing factors, contributions, final score and tie order in run diagnostics. Initial convenience may use a labelled proximity proxy; final ranking/validation uses supported travel metrics.

Tests: hand-computed vectors, orthogonal/identical/zero vectors, fractional weights, no interests, missing quality, all-zero weights, stable ties, mandatory/excluded conflict, ranking changes with one preference, no NaN/INF. Score bounds and contribution sum must hold.

## 3. Knapsack.php - mandatory reserves and optional budget selection

Use integer money, not rounded floating-point totals. Compute required outlays first: mandatory attraction fees, destination transfers, fixed transport/return legs, food/rest allowances where configured, accommodation nights/rooms, verified permit/guide allowances, and contingency. Distinguish per-person and per-group costs. A hotel allowance is not a booking.

`remaining_activity_budget = total_budget - mandatory_and_fixed_reserve`.

If negative, return an infeasible budget diagnostic before optional selection. Unknown mandatory cost cannot become zero; request an explicit documented allowance or return incomplete evidence. Mandatory attractions are excluded from optional knapsack and included exactly once in totals. Mandatory destination transfers are reserved independently of attraction fees.

For optional item i, cost c[i] is integer minor units and utility v[i] is a nonnegative scaled score. Recurrence:

```text
F(i,b) = F(i-1,b)                              if c[i] > b
F(i,b) = max(F(i-1,b), F(i-1,b-c[i]) + v[i])   otherwise
```

Implement a sparse Pareto frontier in PHP initially: copy previous states per item, add at most one copy of the item, prune dominated (higher cost, no higher value) states, retain predecessor state IDs for exact reconstruction. Break equal-value ties by lower cost then stable ID order. Zero-cost items with positive utility may be included once; no update may reuse the same item in its own iteration.

Worst-case state growth remains large; impose candidate/budget/state limits. If dense DP is used for bounded fixtures, complexity O(nB) time and O(B) value storage, with immutable predecessor decisions for safe reconstruction. Never allocate NPR budgets as an unbounded PHP minor-unit array. Optional capacity coarsening must round item costs up and capacity down, document reduced selection quality, and validate exact original costs afterward. Return a bounded-resource diagnostic if limits are exceeded; do not silently label an unrelated greedy result as exact knapsack.

Knapsack is exact only for its independent per-item surrogate costs. Routing cost depends on selected order. Reserve travel provisionally, then recompute supported route and every cost line; remove lowest marginal-utility optional items/repair until feasible or bounded failure. A knapsack solution alone does not prove time, route, or total-budget feasibility.

Tests: compare selected values to brute-force subsets for small n; exact fit, zero capacity, no items, negative input rejection, item too costly, zero-cost items, ties, mandatory cost exhaustion, unknown costs, per-person expansion, reconstruction uniqueness and reserve-underestimate repair.

## 4. GeographicClusterer.php - grouping places into candidate days

`GeographicClusterer` reuses the existing Haversine utility for proximity, then respects supported travel and daily capacities. It does not implement a second distance utility or certify final schedule feasibility.

### 4.1 Existing supporting Haversine utility

Implemented API: `App\Algorithms\Haversine::validate(float $latitude,float $longitude):void`, `meters(float $lat1,float $lng1,float $lat2,float $lng2):float`, `kilometers(...):float`. The implementation uses the numerically stable equivalent `2R atan2(sqrt(clamp(h,0,1)),sqrt(max(0,1-h)))`, R=6,371,000 m, finite/range validation, zero for identical positions and clamping near antipodes. It is O(1) time/space per pair; it ignores ellipsoidal shape, elevation, access, terrain and traffic. Known equatorial, New York/London, dateline, polar, antipodal and invalid-coordinate cases pass deterministic tests. Nearby supports polar/dateline boxes and ranks at most 2,000 candidates; explicit truncation means global nearest-K coverage is incomplete beyond that ceiling. Geographic grouping remains unimplemented.

Convert degrees to radians. For two points, `h = sin²(dLat/2) + cos(lat1)*cos(lat2)*sin²(dLon/2)` and `distance = 2*R*asin(sqrt(clamp(h,0,1)))`, using a documented mean-Earth radius (6,371,000 m). Normalize longitude differences. This estimates great-circle proximity only.

Query a coordinate bounding box, then refine with Haversine in PHP. Handle boxes crossing the antimeridian and polar cases; do not let missing coordinates become zero coordinates. Nearby/along-route suggestions remain optional until supported access/time/cost checks pass.

### 4.2 Deterministic grouping

Use deterministic geographic seeds (mandatory regions first, then farthest eligible place by stable tie-break), assign candidates to the nearest viable group, and rebalance by available visit+travel time. This is an original bounded grouping heuristic, not a guarantee that geography alone creates feasible days. Use road matrix distances where available; do not cluster across unsupported region transfers. Respect ordered trekking stages when supplied by a later supported workflow and mandatory destination day coverage.

Tests: identical/known fixture coordinates, symmetry, near-antipodal finite result, missing/range-invalid coordinates, antimeridian radius, deterministic groups, over-capacity day, required region and disconnected transfer.

## 5. Provider boundary - existing directed travel matrix

The existing `App\Services\Geographic\DistanceMatrixService` obtains supported OSRM road matrices; `RoutingService` obtains road-route geometry. Application services map provider longitude/latitude ordering to application IDs and pass bounded matrix snapshots into the pure algorithms. Matrix entries retain directed distance/time, profile, source, retrieval time, freshness, and available/unreachable/error state. Missing/null is unreachable for routing purposes, never free travel. Request table entries for all required endpoints including start/end and day accommodations. Persist the snapshots used in a saved version during the later generation-integration step.

These are existing provider services, not additional core algorithm classes. No Dijkstra implementation is required to use the supported OSRM matrix. The algorithms must not call either provider service directly.

Boundary tests: directed asymmetry, disconnected legs, selected metric consistency, OSRM coordinate ordering and ID mapping, partial matrix failure and stale cache. HTTP fakes isolate provider behavior; no live internet in ordinary correctness tests.

## 6. NearestNeighbor.php - initial visiting order

Nearest neighbor chooses the cheapest reachable unvisited stop from the current stop, with stable ID tie-breaking; fixed end/return is handled explicitly. Preserve locked anchors. If a greedy choice strands required stops, attempt bounded feasible insertion/alternative seeds; never report a disconnected path as complete. O(n²) for a matrix-based pass.

## 7. TwoOpt.php - feasible route improvement

2-opt considers segment reversals while holding fixed endpoints and locked anchors. **OSRM matrices may be asymmetric**: the symmetric four-edge delta is insufficient because internal edge directions reverse. Recompute full directed candidate cost, including every reversed internal edge, then reschedule the affected day through an injected feasibility callback backed by `ScheduleOptimizer`. Accept only strictly improving feasible moves; reject moves that break required visits, time windows, locks, stage order, or budget. Preserve the incumbent when no better move is feasible.

A full-cost implementation is O(n³) per pass; bounded passes/stop count are appropriate initially. Record selected objective (seconds or meters), initial/final cost, accepted swaps, attempted moves, elapsed time and termination reason. Optimizing one metric must not mix minutes and kilometers. Open routes do not gain a fictitious return leg. Day/region partitioning and scheduling handle multi-day constraints; TSP does not solve them alone.

Tests: known improving route, already efficient order, directed-reversal counterexample, fixed start/end/return, zero/one/two stops, duplicate visits rejected, disconnected leg, locked anchors, mandatory preservation, stage order, and final cost <= baseline. Exhaustive small-route enumeration is an evaluation oracle, not a promise of global optimality from 2-opt.

## 8. ScheduleOptimizer.php - scheduling, bounded repair and validation

`ScheduleOptimizer` owns timetable construction, scheduling repairs and a separately callable validation operation. Validation must recompute constraints from the complete proposed timetable rather than trusting cached success flags from construction. It can validate algorithm-generated, manually edited and replanned proposals without requiring a separate validator algorithm class. Trip ownership and authorization remain the responsibility of application policies/services before invoking these pure calculations.

Dates are inclusive in the trip timezone. Build each day's explicit start/end, origin/end point and required transfer/rest commitments. Date exceptions override weekly hours; split intervals and overnight hours are expanded into actual dated windows. Unknown relevant opening hours are reported as unknown rather than assumed open.

For each proposed insertion:

1. Add supported travel from previous location, rounding duration conservatively to the scheduler precision.
2. Set arrival to the later of travel completion and a valid opening interval; include any wait.
3. Require the entire visit plus onward/return obligations to fit closing time and the day's availability.
4. Place meal/rest blocks within configured windows, including travel if the break changes location. Rest/meal time cannot disappear to fit another attraction.
5. Update walking/travel/visit totals and all cost components. Maintain required regions, locked appointments and trekking prerequisites.
6. If insertion fails, try another position/day or remove only optional activity with a recorded reason. Bound repair passes and runtime.

The final validation operation checks every generated, manually edited and replanned proposal: dates/timezone, supported coordinates/legs/modes, chronological nonoverlap, opening windows, visit/travel/break time, daily availability, mandatory destinations and attractions, exclusions/duplicates, locks/completed facts, walking limits, and exact full budget. Flexible preference changes may yield a displayed over-budget alternative, but it is not a successful within-budget plan until the user explicitly changes the cap.

Return structured statuses: feasible, infeasible, or incomplete_data. Never activate incomplete_data as fully feasible. Violations include codes, affected day/place, required versus available time/money, and concrete proposed adjustments. Bounded failure means no feasible plan was found by the heuristic, not proof that no mathematical solution exists.

## 9. Integrated pipeline and replanning

```text
validate complete input and snapshot revision
resolve mandatory destinations, attractions, locks and completed work
load/filter candidates and opening/cost evidence
PreferenceScorer: rank eligible candidates and explain factor contributions
reserve fixed/mandatory costs and supported transfers
Knapsack: select optional activities under provisional remaining budget
application service: obtain supported directed matrix for selected stops and endpoints
GeographicClusterer: group selected and mandatory places by viable day/region
NearestNeighbor: construct a reachable initial order per day
ScheduleOptimizer: build and check the initial dated timetable
TwoOpt: improve directed routes using the ScheduleOptimizer feasibility callback
ScheduleOptimizer: recompute complete costs and validate; perform bounded repairs
if feasible: persist proposed version and explanation
otherwise: record diagnostics and retain existing active version
user confirms -> revalidate revision -> atomically activate
```

Replanning uses actual spent, remaining commitments, reported current position/time, completed and locked stops, and updated provider facts. Generate a separate proposal; preserve history and event identities. Weather-triggered alternatives and assistant modifications invoke this same pipeline. No saved-plan mutation occurs merely because a forecast changed or an assistant returned text.

## 10. Evaluation and acceptance

Algorithm implementation phase adds pure PHPUnit unit tests and small brute-force oracles; integration phase adds feature/database tests. Record real results only: fixture/data version, candidate/day count, initial/final route metric, budget exactness, scheduled/rejected activities and reasons, zero hard violations, time/state/iteration bounds, provider calls/cache hits, and measured runtime.

No accuracy percentage, performance threshold achievement, optimality ratio, or user study is claimed here. Proposed initial configurable guardrails for evaluation: 14 trip days, 60 scored optional candidates, 12 visits/day, 50 2-opt passes and 20 repair iterations; these are design starting points to benchmark, not measured capacity or fixed final product limits. Knapsack state and routing-matrix limits must also be explicit and tested.

Acceptance for the algorithm-only step: the six named core classes exist, their responsibilities and units are documented, pure tests verify correctness and failure boundaries, and the existing Haversine/provider behavior is preserved. Eligibility filtering and mandatory/fixed-cost preparation are explicit service-boundary responsibilities; a low score or optional-selection result cannot discard a mandatory stop. No generation job, live data change or itinerary activation is implied by implementing these routines; those belong to the next integration step.
