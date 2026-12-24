# Trip and itinerary workflow, and itinerary generation

The first part follows a trip from creation to an active itinerary, as implemented. The second part, from [Engine](#engine), explains how a sightseeing proposal is calculated. Treks use `TrekPlanner`: they share versions, activation and the popup, but not the engine below, automatic sync or itinerary editing. Tables and statuses are in [DATABASE_DESIGN.md](DATABASE_DESIGN.md#trip-and-itinerary-tables-as-implemented). Algorithm details are in [ALGORITHM_DESIGN.md](ALGORITHM_DESIGN.md) and [ALGORITHMS.md](ALGORITHMS.md). Package recommendations are a separate feature: [SCRAPED_PACKAGE_RECOMMENDATIONS.md](SCRAPED_PACKAGE_RECOMMENDATIONS.md).

## Creating a trip

1. The traveller opens **New trip** (`/app/trips/create`), a three-step form: Places (name, destinations in order, start and end), Dates and people (dates, daily hours, budget, party) and Your style (interests, transport, pace, rest days). The home page form can prefill destination, dates and party size. A trip can also be started from a package recommendation or a trek route. All paths go through `TripDraftService::create`.
2. The traveller's defaults (pace, indoor or outdoor, interests, transport mode, currency) are copied onto the trip, and what the form submits replaces them. Later profile changes do not alter the trip. The three-step form always uses NPR. Later changes are made on a single edit form.
3. A trip with a destination or trek route becomes `planned`. It stays `draft` if the traveller saves it as a draft or has chosen nowhere to go.
4. The trip page lists what is still missing for planning: destination, a start location (picked from search, or a name the destination catalog knows), a named end location, a supported transport mode, the date limit and one planning day per destination.
5. The traveller adds places (optional) and chooses **Generate itinerary**. Nothing is generated automatically.

`TripLifecycle` works out draft, upcoming, current, completed, archived and deleted. Only draft, upcoming and current trips can be changed.

## Explore and Saved choices

Two different lists exist:

| List | Belongs to | Stored in | Effect on itineraries |
|---|---|---|---|
| **Saved choices** | One trip | `trip_attraction_preferences` | Planned and synced |
| **Saved places** | One traveller | `saved_places` | A personal wish list. Never added to a trip by itself; the interest tags of saved places count a little in ranking |

- In Explore with a trip selected, adding a place or **Select place** saves it to that trip at once (`PUT /app/trips/{trip}/stops`). Without a trip, a signed-in traveller saves to Saved places. A visitor only adds to the road preview.
- A choice has a priority (`must_visit`, `preferred`, `excluded`), whether it is a selected stop (`is_selected`), an order and an optional date. An unselected or excluded row is not scheduled.
- A map (OpenStreetMap) place becomes an attraction marked `needs_review` when selected.

## Generating a proposal

1. **Generate** posts the trip's `input_revision`, an `idempotency_key` and the latest run the page saw. The server freezes the inputs into a `generation_runs` row and queues one job.
2. A popup opens over the current page. There is no waiting page.
3. The job produces **one** proposal: an `itinerary_versions` row with status `draft`, its days, stops, route legs and estimates.
4. When it succeeds the popup opens the proposal. A plan that cannot be made ends as a failed run with its reasons, and nothing already saved changes.

A repeated click or a replayed request returns the existing run. A second job is not created for a revision that already has a pending or matching completed run. The Generate button is hidden while a proposal or active itinerary matches the trip.

### The popup

`resources/js/generation-modal.js` shows four steps (Preparing your itinerary, Finding suitable destinations, Organizing daily schedules, Optimizing travel routes), advanced by the stage the job reports.

- It checks after 1.2 seconds, then less often, up to every 10 seconds. After 60 seconds it says planning is taking longer than usual, and after 10 minutes it stops with **Retry**. Five lost checks in a row also offer **Retry**.
- **Hide** leaves the job running, and the button then reads **View your itinerary** when it is done. **Cancel** cancels the run.
- A trip opened while a run is pending reopens the popup. A pending run's address redirects there.
- Without JavaScript the form still posts and the trip page says to reload.

## Selecting and activating a proposal

Generation does not offer several alternatives to choose between. The traveller reviews the proposal and chooses **Activate itinerary**. Edits and "Add to date" create further drafts, so a trip can hold several versions; all are listed on the trip page.

Activation (`ItineraryGenerationRuns::activate`) locks the trip and requires that the proposal is still a `draft`, was built for the current `input_revision`, and that the active version has not changed since the page was loaded. The previous active version becomes `superseded`, visit progress is carried over, and the proposal becomes `active`. A trip has at most one active version, enforced by the database.

## What is kept

Every proposal, edit and sync is stored in MySQL as a new version. Versions are never overwritten or restamped, and reloading or going back shows the saved data. `TripItineraries` derives what the trip page shows:

| State | Meaning |
|---|---|
| `not_generated` | No version yet |
| `generating` | A run for the current revision is pending |
| `proposed` | A draft for the current revision is waiting |
| `selected` | The active itinerary matches the trip |
| `outdated` | Saved versions were built for earlier settings |
| `failed` | The run for the current revision failed |

These are not stored columns.

## Managing the active itinerary

- **Visit progress** (planned, in progress, completed, skipped) is recorded only on the active version, in `itinerary_stops.status` and `visit_records`.
- **Edits** (reorder, move, remove, lock a time, change visit length or a day's start, add a date from Explore, optimize a day) are checked again and saved as a new `draft`. The active version stays until the draft is activated. Saving cancels a generation still waiting. A visit removed by hand is not added back by sync or by generating again, until the place is made a must-visit or added to a date.
- **Optimize this day** shortens the travel time of one day without moving fixed, started or finished visits. The new version keeps and shows the order, travel time, distance and transport cost before and after (`algorithm_summary_json.optimization`), or says that no shorter order was found.
- **Calendar** and **PDF** views read the saved versions.

## Automatic sync with Saved choices

When the traveller changes only Saved choices and then opens the active itinerary, `ItinerarySync` updates it without a Generate step. The itinerary page submits this itself (`POST /app/trips/{trip}/itinerary-sync`), with an **Update now** or **Try again** button as fallback.

It applies only when all of these hold:

- the trip is editable and is not a trek;
- there is an active version built for an earlier revision;
- no run for the current revision is pending or completed;
- trip type, dates and day windows, destinations, budget and currency, party size, pace, indoor or outdoor, interests, transport mode, start and finish are all unchanged.

Result: a new version with `version_reason = replan`, activated immediately; the previous one is kept as `superseded`.

- New places try their chosen date first, then the position adding the least straight-line distance. Days before today are not changed, and nothing is placed ahead of a visit that already happened.
- Existing visits keep their day and order; locked times, visit lengths and progress are kept. Free time and map suggestions may be dropped to make room.
- Withdrawn places are removed unless already started, completed or skipped.
- Up to 30 new places are tried at once. A place that does not fit stays in Saved choices and is listed on the itinerary with the reason.
- If current visits no longer fit, or road times are unavailable, nothing is changed and the reason is shown.

Any other setting change needs **Generate updated itinerary**.

## Revision rules

`trips.input_revision` starts at 1 and records which version of the planning inputs a plan belongs to.

| Change | Raises the revision |
|---|---|
| Dates, daily hours, day windows, destinations, budget, party, pace, interests, transport, start or end, indoor or outdoor, trek route | Yes |
| Saved choices: add, remove, priority, order or date | Yes |
| Title, description, archive, restore, mark completed | No |
| Saving with nothing changed | No |

- A version is **outdated** when its run's `input_revision` differs from the trip's.
- Every change sends the revision it was made from. A stale one gets a 409 and nothing is saved.
- The edit form also sends a `details_token`, so an old tab cannot undo a rename.
- A run is failed with `revision_changed` if the trip moved on before or while it was planned. A run that finishes after a newer completed one is cancelled as `superseded`.
- Itinerary saves also check that no newer run exists.

## Engine

## Before (engine `transport-estimates-v3`)

1. A request froze the trip into a snapshot and queued a job.
2. The whole trip was solved at once: one shortlist, one routing matrix, one grouping, one schedule.
3. Any of these failed the whole plan: a trip over 14 days, more than 60 matrix points, one day that 20 repair attempts could not fix, or one leg without a price.
4. No travel days. A 200 km drive had to fit beside a normal day of visits.
5. `composer run dev` did not match the queue's limits, and nothing told the traveller that no worker was running.

**Why long trips failed:** first the fixed 14-day cap; then, for anything near it, the all-or-nothing schedule, the missing travel days, the single matrix, and unpriced legs counted as an unknown (so failing) cost. In the running app no worker was processing the queue either, so requests stayed "queued" for good.

## Now (engine `complete-journey-v6`)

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

`CompleteJourneyPlanningTest` plans real journeys against an offline road service and checks every plan for overlaps, order, dates, repeats and the return. `ItineraryQueueReliabilityTest` covers the life of a request. `ItineraryPersistenceTest` covers states and revisions, `ItinerarySyncTest` covers sync, and `generation-modal.test.js` covers the popup. `tests/Integration/MySqlItineraryGenerationTest` runs competing processes on MySQL (run it on its own).

## Known limits

- Most places are provisional: hours, visit length and fees are often assumed. The plan says so at each stop.
- Few reviewed fares exist, so public transport legs are often "Not priced".
- With few places in a destination, a long stay has light days with free time.
- Bus times are estimates from distance. No timetable, departure or bus park in the start city is known.
- Map suggestions are only as good as OpenStreetMap. Some are minor or misnamed.
- The search is bounded, so a plan is good and valid, not proven best.
- Lodging is a suggested area only; nothing is booked or priced.
