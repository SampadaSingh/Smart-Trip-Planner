# Itinerary generation

How a sightseeing trip becomes a proposed itinerary. Treks use `TrekPlanner` and are not covered here. Algorithm details are in [ALGORITHM_DESIGN.md](ALGORITHM_DESIGN.md) and [ALGORITHMS.md](ALGORITHMS.md). Package recommendations are a separate feature: [SCRAPED_PACKAGE_RECOMMENDATIONS.md](SCRAPED_PACKAGE_RECOMMENDATIONS.md).

## Before (engine `transport-estimates-v3`)

1. A request froze the trip into a snapshot and queued a job.
2. The whole trip was solved at once: one shortlist, one routing matrix, one grouping, one schedule.
3. Any of these failed the whole plan: a trip over 14 days, more than 60 matrix points, one day that 20 repair attempts could not fix, or one leg without a price.
4. No travel days. A 200 km drive had to fit beside a normal day of visits.
5. `composer run dev` did not match the queue's limits, and nothing told the traveller that no worker was running.

**Why long trips failed:** first the fixed 14-day cap; then, for anything near it, the all-or-nothing schedule, the missing travel days, the single matrix, and unpriced legs counted as an unknown (so failing) cost. In the running app no worker was processing the queue either, so requests stayed "queued" for good.

## Now (engine `hybrid-segments-v4`)

The local rules make every decision. Published packages only nudge the ranking.

| Step | Class | What it does |
|---|---|---|
| 1. Capture | `ItineraryInput` | Checks and freezes dates, windows, pace, budget, transport, interests, travel history, places and package evidence |
| 2. Rank | `AttractionRanker` | Must-visit, then chosen, then matching an interest, then the rest. Alternates between the selected interests. Gives each stop its reason |
| 3. Skeleton | `TripSkeleton` | Shares days between destinations, adds travel days, splits the trip into segments |
| 4. Route | `SegmentTravelMatrix` | One small routing matrix per segment |
| 5. Schedule | `SegmentSchedule` | Fills days, repairs them, keeps must-visits, balances and orders visits |
| 6. Validate | `ScheduleOptimizer::validate` | Checks the joined trip once more, all days together, including the budget |
| 7. Save | `ItineraryProposalWriter` | Stores a draft that the traveller can edit or activate |

- **Pace is a maximum:** 3, 5 or 8 visits a day for relaxed, balanced and packed.
- **Repair order:** drop the lowest-ranked optional visit and retry, move it to another day, try a nearby replacement (10 km), then swap in better-ranked places that now fit. Only a day with no possible schedule at all stops a plan.
- **Must-visit places** push out optional ones. One that is physically impossible is listed with its exact reason (closed, too far, no time, unknown data).
- **Every stop has a reason**, for example "Matches: Culture & Heritage", "You selected this place", "Recommended from similar itineraries" or "Nearby alternative to …".
- **Unpriced legs** (no fare, or only in another currency) stay in the plan as "Not priced", are left out of the total, and the page says how many there are.

### Long trips

- The limit is `PLANNER_MAX_DAYS` (default 30).
- Days go to destinations by how many usable places each has; every destination gets at least one.
- A leg of 3 hours or more makes a **travel day** with at most one visit and wider hours (05:00–22:00). A journey longer than a day is split over several days, with its fare counted once.
- Stays are cut into segments of at most 7 days, smaller if the matrix limit requires it. Trips of up to 7 days still use one matrix. A place is never used twice.
- If the return journey cannot fit, the visits are kept and the page says the return is not planned.

### Travel history

`TravelHistory` reads the traveller's own completed stops, saved places and past trips. Visited places rank lower than new ones; interests from past trips count a little.

### Published packages as evidence

`PackageItineraryEvidence` matches the names of catalogue places in published packages. It returns numbers only: how often a place appears in trips of similar length (10% of the score), its usual position (used to break ties between equally good orders), and where such trips stay ("Where to stay"). No package text, times or day plans are copied, packages cannot add a place that is not in the catalogue, and every place still passes the same checks. `PLANNER_PACKAGE_EVIDENCE=false` turns it off.

## Queue and timeouts

The job runs on the `itineraries` connection. It needs a worker:

```
php artisan queue:work itineraries --timeout=120
```

`composer run dev` starts one. In production, run it under a process supervisor and restart it after each deployment.

| Limit | Value | Purpose |
|---|---|---|
| Job timeout | 120 s | A run normally takes a few seconds |
| Lease | 150 s | After this another worker may take the run over |
| `retry_after` | 180 s | The queue hands the job out again |
| Notice | 30 s | The page explains that a queued or running plan is slow |
| Stalled | 600 s | "Try again" puts the same run back on the queue |

They must stay in this order (a test checks it). Failed and impossible runs are logged with the trip, run and reason. PHP on Windows cannot stop a job at its timeout (no `pcntl`), so there the lease ends a stuck run.

## Settings

All in `config/planner.php`: limits, pace, ranking weights, travel-day rules, evidence and queue times.

## Tests

`HybridItineraryPlanningTest` (new) covers short and long, city and intercity trips, travel days, split journeys, matrix size, must-visit places, fares, matching, repair, replacement, evidence, history, the queue and failures. `ItineraryGenerationTest`, `SightseeingTripPlanningTest` and `VillageDestinationPlanningTest` cover the existing behaviour.

## Known limits

- Most places are provisional: hours, visit length and fees are often assumed. The plan says so at each stop.
- Few reviewed fares exist, so public transport legs are often "Not priced".
- With few places in a destination, a long stay has light or empty days.
- The search is bounded, so a plan is good and valid, not proven best.
- A daily window after closing time (for example 17:00–21:00) has nothing to schedule and fails with that reason.
- Lodging is a suggested area only; nothing is booked or priced.
