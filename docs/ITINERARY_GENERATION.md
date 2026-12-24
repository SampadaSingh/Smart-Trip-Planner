# Itinerary generation

How a sightseeing trip becomes a proposed itinerary. Treks use `TrekPlanner` and are not covered here. Algorithm details are in [ALGORITHM_DESIGN.md](ALGORITHM_DESIGN.md) and [ALGORITHMS.md](ALGORITHMS.md). Package recommendations are a separate feature: [SCRAPED_PACKAGE_RECOMMENDATIONS.md](SCRAPED_PACKAGE_RECOMMENDATIONS.md).

## Before (engine `transport-estimates-v3`)

1. A request froze the trip into a snapshot and queued a job.
2. The whole trip was solved at once: one shortlist, one routing matrix, one grouping, one schedule.
3. Any of these failed the whole plan: a trip over 14 days, more than 60 matrix points, one day that 20 repair attempts could not fix, or one leg without a price.
4. No travel days. A 200 km drive had to fit beside a normal day of visits.
5. `composer run dev` did not match the queue's limits, and nothing told the traveller that no worker was running.

**Why long trips failed:** first the fixed 14-day cap; then, for anything near it, the all-or-nothing schedule, the missing travel days, the single matrix, and unpriced legs counted as an unknown (so failing) cost. In the running app no worker was processing the queue either, so requests stayed "queued" for good.

## Now (engine `complete-journey-v5`)

A trip is a journey first: getting there, changes and meals on the way, time at the destination, nights and the way back. Catalog places are added to that frame, so a destination without any still gets a complete plan. The local rules make every decision. Published packages only nudge the ranking.

| Step | Class | What it does |
|---|---|---|
| 1. Capture | `ItineraryInput` | Checks and freezes dates, windows, pace, budget, transport, interests, travel history, places and package evidence |
| 2. Rank | `AttractionRanker` | Must-visit, then chosen, then matching an interest, then the rest. Alternates between the selected interests. Gives each stop its reason |
| 3. Skeleton | `TripSkeleton` | Shares days between destinations, adds travel days, splits the trip into segments |
| 4. Route | `SegmentTravelMatrix` | One small routing matrix per segment |
| 5. Schedule | `SegmentSchedule` | Fills days, repairs them, keeps must-visits, balances and orders visits |
| 5b. Free time | `FreeTimePlanner` | Gives thin days a meal, time to explore and map suggestions, checked by the same scheduler |
| 6. Validate | `ScheduleOptimizer::validate` | Checks the joined trip once more, all days together, including the budget |
| 7. Save | `ItineraryProposalWriter` | Stores a draft that the traveller can edit or activate |

- **Pace is a maximum:** 3, 5 or 8 visits a day for relaxed, balanced and packed.
- **Repair order:** drop the lowest-ranked optional visit and retry, move it to another day, try a nearby replacement (10 km), then swap in better-ranked places that now fit. Only a day with no possible schedule at all stops a plan.
- **Must-visit places** push out optional ones. One that is physically impossible is listed with its exact reason (closed, too far, no time, unknown data).
- **Every stop has a reason**, for example "Matches: Culture & Heritage", "You selected this place", "Recommended from similar itineraries" or "Nearby alternative to …".
- **Unpriced legs** (no fare, or only in another currency) stay in the plan as "Not priced", are left out of the total, and the page says how many there are.

### The journey

- **Stops on the way** (`JourneyLegs`): a leg of 40 km or more gets a 30 minute meal stop after each 4 hours.
- **Hubs** (`TransferHubs`): a village is rarely on a bus route. By bus the plan changes at the town the catalog files the village under, or else the nearest town within 40 km, and continues with a local ride. Kathmandu to Bandipur changes at Dumre. No hub is listed by hand.
- **Speed:** drives between towns are planned at no more than 40 km/h on average, because the router is too optimistic for Nepal's highways.
- **Road data:** when there is no road route, or it is over 4 times the straight line (the router going around a missing link), the leg is estimated and marked "estimated".
- **Start:** a typed start without coordinates is looked up in the destination catalog (`LocationResolver`).
- **Defaults:** without a transport mode the plan uses the bus, and without a budget there is no cap. The plan says so.

### When little is known

| Level | Situation | Plan |
|---|---|---|
| 1 | Catalog places everywhere | Normal plan |
| 2 | Few places somewhere | Thin days get free time and map suggestions |
| 3 | No catalog places | Journey, meals, free time and map suggestions |
| 4 | No usable road route | As above, with estimated main legs |

`DestinationSurroundings` reads suggestions from the imported OpenStreetMap places within 6 km. They are labelled "not verified" and have no price or hours. Signs, gates and closed sites are skipped. A plan still fails, with the reason, when transport alone exceeds the budget or the journey cannot fit the dates.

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

Every request is a `generation_runs` row: `queued` → `processing` → `completed`, `failed` or `cancelled`. It stores the job ID, the current stage, the time of each step, a heartbeat and the failure reason.

The job runs on the `itineraries` connection (database driver) and needs a worker:

| Where | Worker |
|---|---|
| Local, `php artisan serve` or XAMPP | Nothing to do. With `APP_ENV=local` a request starts a worker that ends when the queue is empty. Its output is in `storage/logs/itinerary-worker.log` |
| Local, `composer run dev` | Starts a permanent one |
| By hand | `php artisan queue:work itineraries --timeout=120` |
| Production | `deploy/supervisor/smart-trip-planner.conf`, `PLANNER_AUTO_WORKER=false`, cron for `schedule:run`, and `php artisan queue:restart` after each deployment |

| Limit | Value | Purpose |
|---|---|---|
| Job timeout | 120 s | A run normally takes a few seconds. Also checked at every heartbeat, because PHP on Windows cannot stop a job |
| Lease | 150 s | Renewed by each heartbeat. After this another worker may take the run over |
| `retry_after` | 180 s | The queue hands the job out again |
| Attempts | 3 | Then the run fails. The third attempt accepts estimated travel times |
| Notice | 30 s | The page explains the wait, and whether a worker is running |
| Lost job | 60 s | A queued run whose job is gone gets a new one |
| Stalled | 600 s | The page also offers "Try again" |
| Queue deadline | 900 s | With no worker by now, the run fails visibly and can be tried again |

Timeout, lease and `retry_after` must stay in this order (a test checks it). Recovery runs when the progress popup asks for the status and every minute through `itineraries:recover`. Only the worker that holds the attempt token can save a result, so a late or second worker changes nothing.

## Settings

All in `config/planner.php`: limits, pace, ranking weights, travel-day rules, journey rules, free time, evidence, queue times and the worker.

## Tests

`HybridItineraryPlanningTest` (new) covers short and long, city and intercity trips, travel days, split journeys, matrix size, must-visit places, fares, matching, repair, replacement, evidence, history, the queue and failures. `ItineraryGenerationTest`, `SightseeingTripPlanningTest` and `VillageDestinationPlanningTest` cover the existing behaviour.

`CompleteJourneyPlanningTest` plans real journeys against an offline road service and checks every plan for overlaps, order, dates, repeats and the return. `ItineraryQueueReliabilityTest` covers the life of a request. `itinerary-status.test.js` covers the waiting page. `tests/Integration/MySqlItineraryGenerationTest` runs competing processes on MySQL (run it on its own).

## Known limits

- Most places are provisional: hours, visit length and fees are often assumed. The plan says so at each stop.
- Few reviewed fares exist, so public transport legs are often "Not priced".
- With few places in a destination, a long stay has light days with free time.
- Bus times are estimates from distance. No timetable, departure or bus park in the start city is known.
- Map suggestions are only as good as OpenStreetMap. Some are minor or misnamed.
- The search is bounded, so a plan is good and valid, not proven best.
- Lodging is a suggested area only; nothing is booked or priced.
