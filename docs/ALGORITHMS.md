# Native PHP algorithm and scheduling design

Updated **2026-12-02 (Asia/Kathmandu)**. Step 4 implements the six user-selected planning classes under `app/Algorithms/`. This class list supersedes the names and graph scope in earlier plans.

| Class | Entry point | Result |
| --- | --- | --- |
| `PreferenceScorer.php` | `rank(candidates, interests, weights)` | Scores, evidence coverage, factor contributions, matched interests and missing-data reasons |
| `Knapsack.php` | `select(items, budgetMinor, reserve)` | Optional selections, cost, utility, remaining capacity and state count |
| `GeographicClusterer.php` | `group(places, days, matrix, requiredDestinations)` | Candidate day groups, directed travel totals, unassigned visits and diagnostics |
| `NearestNeighbor.php` | `order(stops, matrix, start, end, anchors, objective)` | Complete order or an explicitly incomplete prefix, with attempts and route cost when complete |
| `TwoOpt.php` | `improve(order, locations, matrix, start, end, feasible, anchors, objective)` | Improved or preserved order, objective values, accepted moves and stop reason |
| `ScheduleOptimizer.php` | `optimize(constraints, orders, matrix)` and `validate(constraints, timeline, matrix)` | Dated timetable and independent validation with `feasible`, `infeasible` or `incomplete_data` |

The core accepts explicit values, has no Eloquent, network, queue or clock dependencies, and uses native PHP. Stable ID ties use lexical string order. Use strings for visit, day, destination and travel location IDs. Scoring and routing objectives use floating-point math. Scheduling uses whole Unix seconds, rounding each road leg up. All budget and cost amounts are whole-party integer minor units in one currency. Haversine remains the supporting geographic utility. Dijkstra and curated-graph integration are deferred.

## 1. Application-service boundaries

Authorize the trip and prepare a consistent input revision before invoking the core. Filter inactive, excluded, out-of-region, unsupported and definitely infeasible candidates outside the scorer and selector. Keep mandatory visits in a separate required set throughout. Translate trip destination order into day assignments or dated anchors as needed.

[PlanningSnapshotFactory](../app/Services/Planning/PlanningSnapshotFactory.php) adapts existing [DistanceMatrixService](../app/Services/Geographic/DistanceMatrixService.php) results to a [DirectedTravelMatrix](../app/Data/DirectedTravelMatrix.php) keyed by stable location IDs. Each supported cell has `seconds` and `meters`, with optional whole-party `cost_minor` and `walking_meters` from separate evidence. An explicit null cell is unreachable. A missing cell has unknown support. The same location ID means no movement, with zero seconds, meters and cost. Different IDs need evidence even when coordinates coincide. The adapter retains provider, profile, road-distance type and retrieval time. Provider failures still surface through the existing service. The configured provider profile is driving and the existing table request limit is 20 points. `RoutingService` remains the source of road-route geometry.

The factory's `partyCost(decimal, currency, budgetCurrency, billableUnits)` converts decimal storage strings to two-place minor units without binary floats. The caller supplies the quantity implied by the verified basis, such as party size for per-person fees, one for a group fee, or vehicle count. Unknown amounts or mismatched currencies return null. Zero must be supplied explicitly. Fare lookup, verification of provenance, FX and quantity selection belong to the application layer. Stored DECIMAL columns and schema are unchanged.

`openingHours(attraction, from, until)` reads reviewed intervals through [OpeningHoursService](../app/Services/Planning/OpeningHoursService.php) across the absolute planning range. Date exceptions replace the entire attraction-local calendar day, including incoming overnight spill. The factory returns absolute instants grouped by attraction-local date. Unreviewed raw OSM text is kept out of the availability snapshot.

## 2. Preference scoring

Supply eligible candidates keyed by ID. Each candidate can provide `interests` (a sparse tag-weight map), `factors` (values already normalized to [0,1]) and `missing` (source-specific missing-factor reasons). The normalization of source quality, budget, convenience, pace and verified environmental inputs belongs to the caller. Record reference caps and provenance with the input snapshot. The default weights are interest .30, preferred-place priority .15, quality .15, budget .15, convenience .10, pace .10 and environment .05. These defaults serve trip recommendations; itinerary planning passes its own profile from `config/planner.php` (interest .50, priority, quality, budget and evidence .10 each, environment and history .05 each). A custom profile normalizes its nonnegative weights, treats omitted weights as disabled, and rejects an all-zero profile.

Interest matching is internal cosine similarity. The scorer scales and normalizes finite nonnegative sparse vectors, using tag keys as the common vocabulary. A missing or zero user vector omits the personalized factor. Missing attraction interest evidence is omitted. An explicitly supplied zero attraction vector contributes zero against a nonzero user profile and reports its reason. Orthogonal vectors contribute zero. The score is the weighted sum over available enabled factors after per-candidate renormalization. Coverage reports the available share of the original weight, contributions show effective weights and values, and wholly unscored records sort last. Equal scores sort by lexical ID. The result identifies the scoring revision.

## 3. Optional selection and the required reserve

Prepare mandatory fees, required transfers, provisionally reserved route costs, applicable meals, lodging and other fixed lines outside the selector. Expand per-person and per-group inputs before passing the reserve. The selector subtracts the known reserve from the budget before considering optional items. Known reserve overspend produces an infeasible result. Unknown reserve costs block selection. An unknown optional price is reported and excluded from the known-price result.

Each optional item has a nullable `cost_minor` and nonnegative integer `utility`. The sparse 0/1 dynamic program takes states from the previous item frontier, prunes dominated cost/value pairs, and reconstructs IDs through immutable predecessors. It optimizes utility, then lower cost, then lexical selection among positive-utility items. Positive-utility zero-cost items can be selected at zero capacity and are used once. Zero-utility items are omitted. A resource limit returns an explicit diagnostic without claiming an exact result. A successful selection establishes independent fee-budget feasibility only. The routing and scheduling steps must validate actual travel, elapsed time and full costs. Count each expense once in the final snapshot. For example, provisionally reserved route fares become actual directed leg costs in the timetable, while mandatory admission becomes its visit cost.

## 4. Geographic grouping

Provide selected and mandatory visits keyed by ID with `location`, `destination`, `latitude`, `longitude` and `visit_seconds`. Use `mandatory` and `day` where required. Each day has `start`, nullable `end`, `capacity_seconds`, `max_visits`, and optional `destination`, `start_destination` and `end_destination`. `requiredDestinations` maps destination IDs to minimum distinct days of coverage.

The algorithm places fixed-day and mandatory visits first, seeds required geographic coverage, then fills empty groups with farthest feasible seeds. It prefers nearer groups for the remaining visits, tries insertion positions with directed travel and retries deferred visits once after assignment. Capacity includes visits and rounded directed travel from the origin through the fixed endpoint, if present. Haversine estimates great-circle proximity in meters. Road seconds come from supported matrix cells. A mandatory or fixed-day visit that could not be assigned remains visible as a blocking diagnostic. Optional unassigned visits also carry reasons. Grouping is a heuristic. It can miss viable partitions and does not certify timed visits, breaks or costs.

## 5. Initial order and route improvement

Pass a map of visit IDs to travel location IDs and an explicit origin. A fixed endpoint is a location ID, a return uses the origin ID again, and null means an intentionally open end. Fixed anchors map zero-based visit indexes to visit IDs. Nearest neighbor tries reachable edges in ascending directed objective and lexical ID order. Bounded backtracking explores alternatives when a greedy choice strands the remaining visits or misses the endpoint. An incomplete order has a diagnostic and no complete-route cost. Report the outcome as a search result under the supplied evidence and limits.

2-opt takes the incumbent order and preserves its visit set, endpoints and fixed anchor positions. Each reversal recomputes all directed edges, including internal edges whose direction reversed. It accepts only an improvement beyond the configured tolerance and only when the feasibility callback returns true. Choose either seconds or meters consistently. Prevalidate the incumbent and give the callback the same constraints and evidence as the incumbent. Use `ScheduleOptimizer(maxRepairs: 0)` to evaluate a candidate order unchanged and return true only for `feasible`. A reversal is local search. Matching a small exhaustive example does not establish global route optimality.

## 6. Schedule construction and independent validation

The schedule API consumes this snapshot. Nullable costs and durations represent unknown evidence.

| Input | Contract |
| --- | --- |
| `timezone`, `days`, `budget_minor` | IANA trip timezone, consecutive dated days keyed by `YYYY-MM-DD`, and the nullable trip-wide budget |
| Day | `start` and `end` as local `HH:MM`, `origin`, nullable `endpoint`, and optional `requires_endpoint` for unresolved fixed endpoints. Earlier end time continues on the next date. Include rest days with `max_visits: 0`. Optional `max_travel_seconds`, `max_walking_meters` and `destination` constrain the day. |
| Breaks | Ordered map keyed by break ID under each day. Each break has `earliest` and `latest` local wall times (start floor and finish ceiling), `seconds`, nullable `cost_minor` and optional `location`. An omitted location means stay where the party is. |
| Visits | Map keyed by visit ID with `location`, `destination`, `seconds`, `cost_minor`, and `hours`. Optional `walking_meters`, `mandatory`, `utility` and `lock`. A lock has a required `date` and may have a fixed `start` and `end` as Unix seconds. Day `anchors` lists required visit IDs in relative order. |
| Hours | Null or a map with the attraction IANA `timezone` and `dates`. Each date contains half-open `[opens, closes]` pairs as Unix seconds within that local civil date. An empty date list means a reviewed closure. A missing/null date means unknown. The scheduler joins touching intervals so visits can span midnight when opening is continuous. |
| Other constraints | `fixed_costs_minor` maps unique trip-level expense lines to nullable amounts, `required_destinations` maps region IDs to minimum days, `excluded` lists prohibited visit IDs and `location_destinations` maps reached locations to verified regions. |
| Orders and timeline | Orders map dates to ordered visit IDs. Timelines map dates to chronological events. Every event has `type`, `start` and `end` as Unix seconds. Travel events have `from` and `to`. Visit, break and wait events have `location`. Visits and breaks carry an `id`. |

Construction tries the earliest valid start of each visit or break. It emits supported travel, waiting and mandatory break blocks, and keeps fixed endpoint time. The builder tries alternate break placements in the same visit order within its state limit. Day windows, walking/travel limits and available pricing affect those choices. Include transfers between consecutive days as supported legs by connecting the declared endpoints and origins. The validator reports a discontinuity instead of assuming the party changed location for free.

Bounded repairs try visit repositioning or moving visits to another day, adding an omitted required visit, and dropping optional visits. They preserve locked dates, anchor order and mandatory visits. The result records removed visits, attempted repairs, explored day states and termination. A failed search reports the blocking evidence or violated rule and may include a partial timeline. A feasible result requires an independent check of the complete proposed timeline.

`validate` recomputes the chronology, all expected visits and breaks, travel/visit durations, opening intervals, waiting, walking, end locations, daily limits, exclusions, duplicates, locks, destination coverage and total cost from the snapshot and event list. It ignores any flags or cost estimates supplied inside the events. Unknown evidence yields `incomplete_data` unless the proposal also violates a hard constraint. Known partial cost stays visible as `known_cost_minor`; `total_cost_minor` is null when required cost evidence or events are missing. The validator accepts the same contract for constructed and manually proposed schedules. It does not need the construction order or success flags.

## 7. Resource limits and verification

Defaults are constructor-configurable unless identified as snapshot/provider bounds. Limits count deterministic search work. Time measurements are taken in the test runner.

| Component | Default bounds |
| --- | --- |
| Scoring | 60 candidates and 256 supplied tags per vector |
| Knapsack | 60 optional items, 100,000,000 minor units of remaining capacity and 50,000 cumulative retained predecessor states |
| Grouping (per segment) | 60 places, 14 days, 12 visits/day, fixed seeding and one retry of deferred visits |
| Nearest neighbor | 12 visits/day and 2,000 branch expansions |
| Optimize one day (`ScheduleOptimizer::optimizeDay`) | Neighbour swaps (which can also repair an order that does not fit), then 2-opt with the same limits. Every accepted order passed the full schedule check with less travel time |
| 2-opt | 12 visits/day, 50 passes, 3,300 candidate reversals and an improvement tolerance of 1e-9 in the selected unit |
| Scheduling (limits in `config/planner.php`, see [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md)) | Before 2026-12-22: 14 days, 60 visits total, 12 visits/day, 4 breaks/day, 256 states per day per evaluation and 20 repair evaluations beyond the incumbent |
| Snapshot limits | 16 opening intervals per requested civil date, 68 timeline events/day at default visit/break caps, and 92 days per reviewed-hours adapter range. OSRM uses the configured 20-point request cap. |

PHP 8.4.25 and PHPUnit 11.5.58 on the Windows development host. **40 unit tests, 206 assertions, 0.138 seconds** for the complete Unit suite including existing Haversine checks. **386 tests, 2,065 assertions, 91.267 seconds** for the complete unit/feature suite with SQLite in memory. The three isolated snapshot tests verified exact decimal costing, UTC-to-Kathmandu hours and date closure override, and an end-to-end calculation using one faked OSRM table request.

| Fixture | Observed result |
| --- | --- |
| Preference known answer | Mixed interest/quality score 0.725, interest contribution 0.60, and an unscored row sorted last |
| Knapsack exhaustive oracle | 16 seven-item fixtures matched exhaustive subset cost, utility and selected IDs. Zero-capacity fixture selected two free visits once each in 3 retained states. A 1-state cap stopped before completing a result. |
| Geographic grouping | Dateline fixture grouped the near pair at 50 visit seconds plus 30 road seconds. The disconnected or over-capacity fixtures exposed the affected visits. |
| Nearest neighbor | Stranded greedy branch recovered to a fixed-end 11-second route in 4 branch expansions. Absent and unreachable endpoints produced distinct incomplete reasons. |
| 2-opt | Directed fixture improved 25 to 7 seconds, matching the six-permutation oracle for that fixture, with one accepted reversal in four candidates. A schedule-backed fixture vetoed a faster route when a mandatory stop would miss closing. With adequate hours it accepted 900 to 180 seconds and passed final validation. |
| Timetable and repairs | The dated break/return fixture used 541 travel seconds, 31 walking meters, 2,080 minor units, 3 day states and 0 repairs. One repair moved a mandatory visit to an open day. Two optional removals reduced a separate budget fixture to 40 minor units while retaining the mandatory visit. Validator rejected tampered travel, a missing break and missing return. |
| Snapshot pipeline | Two visits, 840 route seconds, exact 25,600 minor units, zero final violations, one faked provider request. |

Step 5 wires these algorithms into the persisted road proposal workflow. The directed matrix supplies date-effective fare evidence during scheduling and validation. Generation retains the input and provider snapshots, validates the full result before saving, and rechecks ownership and revision at activation. The synthetic benchmarks above measure the native algorithms. For workflow checks and remaining limits, see [PROGRESS.md](PROGRESS.md).
