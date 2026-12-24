# Smart Trip Planner
## Complete Product, Functional, Algorithm, Database, UI/UX and Implementation Specification

**Document version:** 2.1  
**Project level:** BCA Final-Year Software Engineering Project  
**Project type:** Responsive web-based travel itinerary planning and optimization system  
**Primary context:** Nepal, with curated city, intercity, hiking and selected trekking datasets  
**Primary objective:** Generate practical, personalized, time-aware and budget-aware travel itineraries  
**Implementation direction:** Laravel/PHP, MySQL, HTML, CSS, JavaScript, Leaflet, OpenStreetMap and OSRM for supported road-routing requests  
**Methodology:** Waterfall, consistent with the approved project proposal  

---

# 0. How to use this document

This is the master implementation specification for Smart Trip Planner. It combines the project proposal's academic scope with the updated product requirements, user experience, page inventory, algorithms, data model, architecture, implementation plan and testing criteria.

Use it as the source of truth when:
- Designing screens in Google Stitch.
- Implementing the frontend and backend.
- Creating the MySQL database.
- Implementing and testing algorithms.
- Preparing the project report and final defense.
- Deciding whether a proposed feature belongs in the project.

If a feature is not described as a core or supporting feature here, do not silently add it to the initial implementation. Record it as a possible future enhancement instead.

## 0.1 Important scope statement

**Smart Trip Planner is not a booking, reservation or payment platform.**

It does not sell travel packages or process payments. It does not book hotels, flights, buses, taxis, guides, entrance tickets or trekking permits. It does not confirm availability or make reservations on behalf of travelers.

It helps users:
1. Choose destinations and attractions.
2. Rank places according to travel preferences.
3. Optimize the order of selected places.
4. Schedule visits across trip dates and available hours.
5. Estimate transport, activity, food and accommodation expenses using stored assumptions.
6. View the planned route and day-by-day itinerary.
7. Track progress through manual user actions.
8. Recalculate the remaining itinerary when plans change.

All costs are estimates, not quotations or confirmed prices. Users arrange and pay for travel services independently.

---

## 0.2 Specification and implementation

This document states what the product should be and how it should feel. It is not a list of finished features. Sections marked **Implemented** describe the current code; details live in [the workflow](docs/ITINERARY_GENERATION.md), [database](docs/DATABASE_DESIGN.md) and [UI](docs/UI_IMPLEMENTATION.md) documents.

---

# 1. Product vision and definition

Smart Trip Planner is a responsive web application that helps travelers plan multi-day trips by combining preference-based attraction selection, route optimization, day-and-time scheduling, budget estimation and itinerary replanning.

Ordinary travel discovery platforms often show destinations, attractions, reviews or maps. Smart Trip Planner focuses on the planning problem: deciding which places are suitable, which order to visit them in, how much time to allocate, how to distribute them across travel dates and how to adjust the remaining plan when a delay or disruption occurs.

The system must support two related but distinct planning experiences:

- **City and general travel:** attractions, heritage sites, museums, viewpoints, food experiences, parks and other points of interest connected by supported road or urban travel segments.
- **Outdoor and trekking travel:** access to a trailhead, an ordered sequence of villages, settlements, viewpoints, attractions, rest points and overnight stops, with approximate stage information where verified.

The application is intended for travelers planning trips in Nepal. The initial dataset should be manageable and curated, focusing on Kathmandu Valley and Pokhara for general travel, with a limited number of selected outdoor and trekking examples. The project must not claim complete coverage of Nepal.

## 1.1 Core product promise

A traveler should be able to:

1. Enter a destination, starting point and travel dates.
2. Set budget, interests, transport preferences, daily available hours and travel pace.
3. Receive ranked attraction recommendations with understandable reasons.
4. Generate an itinerary with dates, ordered stops, arrival times, departure times and travel legs.
5. See a route overview on a map where supported route information exists.
6. Understand estimated trip costs and category-wise expenses.
7. View the itinerary in a calendar and daily agenda.
8. Save, edit, compare and export the plan.
9. Record progress manually without mandatory GPS tracking.
10. Report a delay, skipped activity or unavailable attraction and regenerate the remaining plan.

## 1.2 What the system is specifically designed to do

The Smart Trip Planner solves one central problem: **turning a traveler's requirements into an organized, practical multi-day itinerary, then adjusting the remaining itinerary when the trip does not go exactly as planned.** It is not simply a directory of tourist places or a map viewer. Its main responsibility is to bring attraction selection, visiting order, travel calculations, time scheduling and expense estimation together in one planning workflow.

### A. Information the traveler provides

The traveler describes the trip by entering or selecting:
- Destination, region or supported trekking route.
- Starting location and, where applicable, desired end location.
- Travel start date and end date.
- Total or preferred trip budget.
- Interests such as culture, heritage, nature, adventure, food or sightseeing.
- Preferred transportation mode or permitted modes.
- Available start and end time for each travel day.
- Travel pace and any must-visit or excluded attractions.
- Trekking-specific preferences when planning a supported outdoor route, such as preferred difficulty and maximum daily walking time.

### B. Work the system performs automatically

After receiving the trip details, the system performs the following connected tasks:

1. **Find candidate places:** retrieve attractions and supported stops from the system database for the selected destination or route.
2. **Check basic feasibility:** exclude or flag places that cannot reasonably fit the trip because of unavailable data, opening hours, trip dates, strict budget limits, visit duration or unsupported access.
3. **Evaluate and rank places:** calculate a preference suitability score for each eligible attraction using the Weighted Scoring Algorithm. The system should explain the main reasons for a place's ranking.
4. **Calculate travel connections:** obtain supported travel distance, estimated duration and estimated transport cost between relevant locations. Use the application's curated graph for its own shortest-path calculation where applicable and an external routing service only for supported road segments.
5. **Optimize the visiting sequence:** apply TSP with the 2-opt heuristic to improve the order of selected stops using a consistent travel-cost measure.
6. **Build a day-by-day schedule:** assign stops to trip dates and time slots, accounting for travel time, visit duration, opening hours, daily availability and reasonable breaks.
7. **Estimate the trip budget:** calculate category-wise and total estimated expenses using available fees and configured cost assumptions. Clearly identify missing or approximate costs.
8. **Present the plan:** show the traveler the ordered itinerary, dates, planned times, travel legs, route overview where supported, estimated expenses and any feasibility warnings.
9. **Support review and editing:** allow the traveler to add, remove, skip or manually reorder places and regenerate the plan when inputs change.

### C. Work the system performs when the trip changes

During a trip, the traveler can manually report that an activity took longer than expected, a place was skipped or unavailable, a delay occurred, or their reported location has changed. The system then:

1. Preserves completed activities and visit records.
2. Uses the latest manually confirmed location and updated time as the new planning context.
3. Rechecks the remaining trip time, opening hours, travel requirements and budget.
4. Re-evaluates remaining candidate places when necessary.
5. Re-optimizes the order of eligible remaining stops.
6. Rebuilds the schedule for the remaining dates and time slots.
7. Calculates the revised estimated expenses.
8. Presents the old and revised plans for comparison and user acceptance.

This is **dynamic itinerary replanning**, not live GPS tracking. The system does not continuously monitor the traveler.

### D. Information the traveler receives

The system's main output is a usable travel plan containing:
- Recommended and ranked attractions with suitability explanations.
- An optimized sequence of selected places.
- A multi-day itinerary with dates and planned arrival/departure times.
- Estimated travel distance, duration and transport cost for supported segments.
- Opening-hour and scheduling feasibility information.
- A calendar and daily agenda.
- A map showing supported route geometry and ordered stops.
- Category-wise and total estimated trip expenses.
- Warnings for unavailable routes, incomplete cost data or activities that cannot fit.
- Revised itinerary versions when the traveler requests replanning.

### E. What remains the traveler's responsibility

The traveler remains responsible for choosing whether to accept the proposed itinerary, arranging and paying for transportation, accommodation, tickets, permits or guides independently, verifying current local conditions, and updating trip progress. The system provides planning estimates; it does not make reservations, process payments or guarantee real-world availability.

### F. End-to-end system workflow

`Trip details and preferences → Candidate attraction retrieval → Constraint filtering → Weighted Scoring and ranking → Travel connection calculation → TSP with 2-opt visiting-order improvement → Day/time scheduling → Budget estimation → Itinerary, calendar and map presentation → Manual progress updates → Dynamic replanning when required`

### G. Primary value to the user

The system reduces the manual effort of researching places, comparing options, arranging the visiting order, checking whether activities fit into each day and estimating trip expenses. It gives the traveler one structured plan and a way to adapt that plan when delays or other changes occur. The value of the project is the **combined planning workflow**, not any single map, recommendation list or dashboard page.

## 1.2 Product roles

### Traveler
- Registers and signs in.
- Manages profile and default travel preferences.
- Explores destinations and attractions.
- Creates and edits trips.
- Generates and reviews itineraries.
- Saves places.
- Views calendar, route and estimated budget.
- Updates trip progress manually.
- Records actual expenses.
- Requests itinerary replanning.
- Exports itinerary information.

### Administrator
- Manages user accounts and roles.
- Maintains destinations, attractions and categories.
- Maintains opening hours, visit durations, fees and seasonal notes.
- Maintains supported transport modes and configurable transport rates.
- Maintains the application-owned graph nodes and edges.
- Maintains curated trekking routes and stages.
- Maintains occasions and local events displayed in the calendar.
- Reviews data quality and system reports.

No separate vendor, hotel, transport operator, payment processor or booking-agent role is required.

---

# 2. Scope boundaries and product rules

## 2.1 Included in the project

- Responsive public landing page.
- User registration, login, logout and profile.
- Destination and attraction discovery.
- Search, filtering and saved places.
- City/general trip creation.
- Intercity trip planning.
- Hiking and selected trekking itinerary planning.
- Preference configuration.
- Weighted attraction scoring.
- Route-order optimization using TSP with 2-opt.
- Supporting shortest-path calculations on the application's curated graph.
- Day-and-time itinerary scheduling.
- Calendar view of planned trip dates and daily activities.
- Occasion and event display when verified data is available.
- Route and map visualization.
- Transport and trip expense estimation.
- Actual expense recording.
- Manual trip progress.
- Dynamic replanning.
- Demo/simulation mode for evaluation.
- Itinerary comparison and version history.
- PDF or print-friendly itinerary export.
- Admin data management.
- Reports and data-quality tools.

## 2.2 Explicitly excluded

Do not implement these as core features:
- Hotel, flight, bus or taxi booking.
- Reservation management.
- Ticket purchasing.
- Online payment gateway or wallet.
- Checkout, cart or order management.
- Travel package sales.
- Vendor marketplace.
- Real-time driver dispatch or ride-hailing.
- Mandatory GPS or background location tracking.
- Live traffic prediction unless a separate verified service is integrated.
- Guaranteed live weather forecasting.
- AI chatbot or generative-AI itinerary generation.
- Machine-learning recommendation model.
- Social feed, public traveler profiles or social networking.
- Complete nationwide road and trail GIS.
- Turn-by-turn mountain trail navigation.
- Claims that route estimates are guaranteed or safety-certified.

## 2.3 Estimate versus transaction

The system may show:
- Estimated bus fare.
- Estimated taxi/private vehicle cost.
- Estimated ride-sharing cost if an administrator-configured assumption exists.
- Attraction entrance fee.
- Estimated meal allowance.
- Estimated accommodation allowance.
- Permit or guide cost where verified data is available.

It must label these as estimates and display the source or assumption where practical.

The system must not:
- Accept payment.
- Confirm a reservation.
- Claim that a service is available.
- Generate a booking confirmation.
- Treat an estimated cost as a paid amount.

Actual expenses are entered by the traveler as records for personal trip tracking. They are not payments made through the application.

---

# 3. User types and main workflows

## 3.1 Main traveler workflow

1. Visitor opens the landing page.
2. Visitor registers or logs in.
3. Traveler explores destinations or starts creating a trip.
4. Traveler selects trip type: City / General, Intercity, Hiking or Trekking.
5. Traveler enters trip dates, starting location, destination or route, budget and daily availability.
6. Traveler selects interests, transport modes and travel pace.
7. For trekking, traveler selects a supported curated route and trekking preferences.
8. System validates input and retrieves candidate places.
9. Weighted Scoring ranks candidate attractions.
10. The route optimizer improves the visiting sequence using TSP with 2-opt for supported multi-stop sets.
11. Supporting shortest-path and travel-estimation procedures provide travel legs.
12. The scheduler assigns activities to dates and time slots while checking constraints.
13. The system produces an itinerary, calendar, map overview, feasibility summary and estimated budget.
14. Traveler reviews, edits and saves the itinerary.
15. During the trip, traveler records progress manually.
16. If a disruption occurs, traveler reports it and requests replanning.
17. System preserves completed activities and creates a revised itinerary version for the remaining activities.

### Implemented planning workflow

`Create trip → Add Saved choices (optional) → Generate → Review one proposal → Activate → Travel and record progress`

Design rules for this flow:

- The traveller decides when to generate. A generated plan is a proposal until activated.
- Saved plans are never lost or overwritten. Each change makes a new version.
- A small change should not cost the traveller their plan: changing only Saved choices updates the active itinerary when it is opened, keeping existing days, order, locked times and progress.
- A change to the settings marks the itinerary outdated and offers to generate an updated one.
- Waiting happens over the page the traveller is on, in plain words, with no job numbers.
- A place that cannot fit is named with the reason, never dropped silently.

Creating a trip is a three-step form (Places; Dates and people; Your style) with a live summary, a shorter grouping than the pages in 12.3. Editing is a single form, where trip type and trek route can be set. Disruption reporting and replanning (steps 16–17) are not implemented; the Saved choices update is not disruption replanning.

## 3.2 Main administrator workflow

1. Admin signs in.
2. Admin opens the administration dashboard.
3. Admin manages destinations and regions.
4. Admin manages attractions and categories.
5. Admin maintains opening hours, fees, durations and tags.
6. Admin maintains transport modes, rates and cost assumptions.
7. Admin maintains graph nodes and edges used by the secondary shortest-path procedure.
8. Admin maintains curated trekking routes, stages and stage relationships.
9. Admin maintains calendar occasions and events.
10. Admin reviews missing coordinates, unverified data and stale records.
11. Admin reviews system usage and itinerary-generation reports.

---

# 4. Trip types and planning behavior

The application uses one trip model with a `trip_type` field, but the planning interface and validation rules change according to the selected type.

## 4.1 City / General Travel

Examples:
- Kathmandu heritage and culture.
- Patan and Bhaktapur day visits.
- Pokhara lakeside and viewpoints.
- Chitwan local exploration.

Inputs:
- Destination or region.
- Starting location.
- Start and end dates.
- Daily available hours.
- Interests.
- Budget.
- Transport modes.
- Travel pace.
- Must-visit and excluded attractions.

Planning behavior:
- Select attractions from the destination dataset.
- Rank them by preference suitability.
- Optimize the order of selected places.
- Calculate supported travel legs.
- Schedule visit times, breaks and meals.
- Check opening hours and daily limits.
- Estimate transport and activity costs.

## 4.2 Intercity Travel

Examples:
- Kathmandu → Pokhara.
- Pokhara → Chitwan.
- Kathmandu → Bandipur → Pokhara.

Planning behavior:
- Represent major cities and transport hubs as locations.
- Use supported road routing for road segments.
- Treat intermediate sightseeing stops as optional itinerary places.
- Include estimated intercity transport time and cost where configured.
- Do not imply that the application books the bus or vehicle.

## 4.3 Hiking / Outdoor Day Trips

Planning behavior:
- Select supported trailheads, viewpoints and outdoor attractions.
- Consider approximate walking duration and difficulty where data exists.
- Include rest breaks and return/access travel.
- Apply maximum walking time and user-selected difficulty constraints.
- Show a clear data-confidence note for approximate distance or duration.

## 4.4 Multi-day Trekking

Trekking is an itinerary and destination-sequence planning feature. It is not detailed turn-by-turn navigation along every footpath.

The system should help answer:
1. How does the traveler reach the trekking starting point?
2. Which village, settlement, viewpoint or destination comes next?
3. Which attractions are located at or near each stage?
4. Where are the known rest points and overnight stops?
5. What is the approximate stage distance, walking duration and elevation change, when verified data exists?
6. How many days are required under the selected walking-hour and rest preferences?

Example sequence:

`Kathmandu → Pokhara → Nayapul → Ghandruk → Tadapani`

The road-access portions may use supported OSRM road routing. Trekking stages use curated ordered stage relationships. Draw a trail polyline only when reliable trail geometry is available. Never connect two coordinates with a straight line and present that line as an actual trail.

Trekking inputs:
- Selected supported route or region.
- Start and end point.
- Travel dates.
- Experience level.
- Preferred difficulty.
- Maximum walking hours per day.
- Preferred maximum daily distance.
- Ascent/descent tolerance, where elevation data exists.
- Rest and acclimatization preference.
- Overnight-stop preference.
- Scenic detour preference.
- Known permit or seasonal constraints.

Trekking safety and data limitations:
- Do not claim that an itinerary is a safety assessment.
- Do not promise trail conditions, accommodation availability or weather.
- Display the last-verified date and source for important stage data.
- Tell users to verify permits, weather, altitude, accommodation and current local conditions.
- Do not recommend unsupported shortcuts.
- If no reliable route alternative exists, state that the system cannot calculate one.

---

# 5. Functional requirements

Requirement IDs should be used in development, testing and the project report.

## 5.1 Authentication and account

| ID | Requirement | Priority |
|---|---|---|
| FR-AUTH-01 | A visitor can register using name, email and password. | Must |
| FR-AUTH-02 | A registered user can log in and log out. | Must |
| FR-AUTH-03 | The system validates email uniqueness and password requirements. | Must |
| FR-AUTH-04 | Passwords are stored as secure password hashes. | Must |
| FR-AUTH-05 | Role-based access distinguishes traveler and administrator. | Must |
| FR-AUTH-06 | A traveler can update profile details. | Must |
| FR-AUTH-07 | A traveler can update default travel preferences. | Should |
| FR-AUTH-08 | A traveler can request password reset if email delivery is configured. | Could |

## 5.2 Destination and attraction discovery

| ID | Requirement | Priority |
|---|---|---|
| FR-DEST-01 | Users can browse supported destinations. | Must |
| FR-DEST-02 | Users can search destinations and attractions by name. | Must |
| FR-DEST-03 | Users can filter attractions by category, interest tag and region. | Must |
| FR-DEST-04 | Destination details show description, image, region and available attractions. | Must |
| FR-DEST-05 | Attraction details show category, location, visit duration, fee and opening hours when available. | Must |
| FR-DEST-06 | Users can save and remove saved places. | Must |
| FR-DEST-07 | Users can add a saved attraction to a trip. | Should |
| FR-DEST-08 | The system distinguishes planned itinerary stops from optional nearby suggestions. | Must |

## 5.3 Trip creation and preferences

| ID | Requirement | Priority |
|---|---|---|
| FR-TRIP-01 | A traveler can create a trip draft. | Must |
| FR-TRIP-02 | A trip stores type, destination/region, start date and end date. | Must |
| FR-TRIP-03 | A trip stores starting location and selected transport modes. | Must |
| FR-TRIP-04 | A trip stores budget amount, currency and flexibility. | Must |
| FR-TRIP-05 | A trip stores daily available start and end times. | Must |
| FR-TRIP-06 | A traveler can select interests and travel pace. | Must |
| FR-TRIP-07 | A traveler can mark must-visit and excluded places. | Should |
| FR-TRIP-08 | A traveler can edit trip details before generation. | Must |
| FR-TRIP-09 | A traveler can save an incomplete draft. | Should |
| FR-TRIP-10 | Trekking trips expose trekking-specific constraints. | Must for trekking |

## 5.4 Itinerary generation

| ID | Requirement | Priority |
|---|---|---|
| FR-ITI-01 | The system retrieves candidate attractions for the selected destination. | Must |
| FR-ITI-02 | The system filters candidates using hard constraints. | Must |
| FR-ITI-03 | The system calculates and displays attraction suitability scores. | Must |
| FR-ITI-04 | The system improves the visit order using TSP with 2-opt. | Must |
| FR-ITI-05 | The system schedules attractions across trip dates. | Must |
| FR-ITI-06 | The system considers opening hours, travel time and visit duration. | Must |
| FR-ITI-07 | The system includes meal and rest breaks where applicable. | Should |
| FR-ITI-08 | The system produces daily estimated expenses and total estimated budget. | Must |
| FR-ITI-09 | The system identifies excluded places and explains why they were not scheduled. | Should |
| FR-ITI-10 | A traveler can manually add, remove or reorder stops. | Must |
| FR-ITI-11 | A traveler can regenerate an itinerary after changing inputs. | Must |
| FR-ITI-12 | The system reports infeasible constraints instead of silently creating an impossible plan. | Must |

## 5.5 Calendar and occasions

| ID | Requirement | Priority |
|---|---|---|
| FR-CAL-01 | A traveler can view a trip in monthly calendar format. | Must |
| FR-CAL-02 | The calendar shows trip dates and day-level activity indicators. | Must |
| FR-CAL-03 | Selecting a date displays that day's planned activities in an agenda. | Must |
| FR-CAL-04 | Users can move between months and select a date. | Must |
| FR-CAL-05 | The calendar distinguishes travel days, rest days and trekking stages. | Should |
| FR-CAL-06 | The calendar can display relevant occasions or local events when verified records exist. | Should |
| FR-CAL-07 | Occasion records include source and verification date. | Must for admin-managed occasions |
| FR-CAL-08 | The system must not invent public holidays, festivals or event schedules. | Must |

Calendar design behavior:
- Desktop: month grid with selected-day agenda panel.
- Laptop: compact month grid with collapsible or stacked agenda.
- Tablet: responsive calendar with agenda below or beside it.
- Mobile: compact month view or date strip with selected-day agenda below.
- Calendar cells should show short indicators, not full activity descriptions.
- The calendar is a planning view, not an external calendar synchronization service in the initial scope.

## 5.6 Route and map

| ID | Requirement | Priority |
|---|---|---|
| FR-MAP-01 | The system displays supported destinations and itinerary stops on a map. | Must |
| FR-MAP-02 | The map distinguishes planned stops and optional suggestions. | Must |
| FR-MAP-03 | Selecting a marker displays relevant place details. | Must |
| FR-MAP-04 | Supported road segments can display route geometry, distance and duration. | Must |
| FR-MAP-05 | The map displays the planned stop order. | Must |
| FR-MAP-06 | Unsupported route geometry is clearly labelled unavailable. | Must |
| FR-MAP-07 | Trekking stages display ordered stage markers and verified details. | Must for trekking |
| FR-MAP-08 | The user can switch between map and itinerary list views. | Should |

## 5.7 Expenses

| ID | Requirement | Priority |
|---|---|---|
| FR-COST-01 | The system estimates transport cost using configured assumptions. | Must |
| FR-COST-02 | The system includes known entrance fees and activity costs. | Must |
| FR-COST-03 | The system can include configurable food and accommodation allowances. | Should |
| FR-COST-04 | The system displays category-wise and total estimated expenses. | Must |
| FR-COST-05 | Users can record actual expenses manually. | Must |
| FR-COST-06 | The system compares estimated and actual expenses. | Should |
| FR-COST-07 | The system displays cost assumptions and labels estimates clearly. | Must |
| FR-COST-08 | The system does not process payments or create bookings. | Must |

## 5.8 Progress and dynamic replanning

| ID | Requirement | Priority |
|---|---|---|
| FR-PROG-01 | A traveler can start and complete an activity manually. | Must |
| FR-PROG-02 | A traveler can skip an activity with an optional reason. | Must |
| FR-PROG-03 | A traveler can manually update the current reported location. | Must |
| FR-PROG-04 | A traveler can report delay or extra time spent. | Must |
| FR-PROG-05 | A traveler can report a closure or unavailable attraction. | Must |
| FR-PROG-06 | The system preserves completed activities when replanning. | Must |
| FR-PROG-07 | The system generates a new itinerary version for remaining activities. | Must |
| FR-PROG-08 | The user can compare old and revised itineraries before accepting. | Must |
| FR-PROG-09 | The system records disruption and replanning history. | Must |
| FR-PROG-10 | Demo mode can simulate time and trip events without fake GPS. | Should |

## 5.9 Administration

| ID | Requirement | Priority |
|---|---|---|
| FR-ADM-01 | Admin can create, edit, deactivate and view destinations. | Must |
| FR-ADM-02 | Admin can create, edit and deactivate attractions. | Must |
| FR-ADM-03 | Admin can manage categories and interest tags. | Must |
| FR-ADM-04 | Admin can manage opening hours, durations, fees and coordinates. | Must |
| FR-ADM-05 | Admin can manage transport modes and cost assumptions. | Must |
| FR-ADM-06 | Admin can manage graph nodes and edges. | Must |
| FR-ADM-07 | Admin can manage trekking routes and stages. | Must |
| FR-ADM-08 | Admin can manage occasions and local events with source details. | Should |
| FR-ADM-09 | Admin can review missing or stale data. | Should |
| FR-ADM-10 | Admin can view basic usage and generation reports. | Should |

---

# 6. Non-functional requirements

| ID | Requirement | Target / description |
|---|---|---|
| NFR-01 Usability | A first-time traveler should be able to create a basic trip without technical assistance. |
| NFR-02 Responsiveness | Core pages must work at mobile, tablet, laptop and desktop widths. |
| NFR-03 Performance | Common pages should load within a reasonable time under the local/demo deployment environment. |
| NFR-04 Algorithm performance | Route generation should complete within an acceptable time for the curated dataset and tested stop count. |
| NFR-05 Security | Passwords must be hashed; protected pages must enforce authentication and authorization. |
| NFR-06 Reliability | Itinerary validation must detect time and opening-hour conflicts. |
| NFR-07 Data integrity | Database relationships and itinerary versions must remain consistent. |
| NFR-08 Maintainability | Algorithms, services, controllers and views should be separated. |
| NFR-09 Accessibility | Use readable contrast, labels, keyboard focus and touch-friendly controls. |
| NFR-10 Transparency | Estimates, user-reported progress, simulated events and unverified data must be labelled. |
| NFR-11 Portability | The application should run in a standard PHP/MySQL development environment. |
| NFR-12 Privacy | Collect only necessary profile and trip data; do not require continuous location tracking. |

---

# 7. Algorithm design

## 7.1 Algorithm classification

The project implements **two primary algorithms**, consistent with the approved project proposal, and **one supporting algorithm**. Keep this classification consistent in the source code, project report, demonstrations and final defense.

### Primary algorithms

1. **Weighted Scoring Algorithm (Weighted Sum Model / Simple Additive Weighting approach):** ranks candidate attractions according to user preferences and trip suitability.
2. **Travelling Salesman Problem (TSP) with 2-opt Heuristic:** improves the visiting order of selected attractions to reduce the total supported route cost.

### One supporting algorithm

3. **Dijkstra's Shortest Path Algorithm:** finds a minimum-cost path between locations in the application's own curated weighted graph. It supports travel-connection calculations and is not a third primary algorithm.

### Other system functionality (not additional headline algorithms)

The following are ordinary system procedures, validation rules or calculation modules. Do not list them as separate algorithms in the project's headline algorithm count:
- **Day/time scheduling:** assigns visits to time slots and checks opening hours, travel time, visit duration and daily availability.
- **Budget estimation:** adds configured transport, entrance, meal, accommodation and other estimated costs.
- **Nearby-place filtering:** uses geographic proximity as a supporting search filter. Any straight-line distance must be labelled as approximate proximity, not road or trail distance.
- **Dynamic replanning:** a workflow that preserves completed visits, updates the remaining constraints and reuses Weighted Scoring, TSP with 2-opt, Dijkstra where applicable and the scheduling procedure. It is a system feature, not a fourth algorithm.
- **Opening-hours and feasibility checks:** apply business rules to determine whether an activity can be scheduled.

Do not describe these procedures as additional standalone algorithms. In academic documentation, state simply: **two primary algorithms (Weighted Scoring and TSP with 2-opt) and one supporting algorithm (Dijkstra's Shortest Path).**

## 7.2 Primary Algorithm 1: Weighted Scoring

### Purpose
Rank candidate attractions according to how well they match the traveler's preferences and trip requirements.

### Inputs
- User-selected interests.
- Importance weights.
- Attraction category and tags.
- Attraction quality/rating where reliable.
- Popularity score where available.
- Entrance fee or cost category.
- Travel convenience.
- Travel-style suitability.
- Seasonal or environment suitability where verified.

### Hard constraints before scoring
Hard constraints are not simply low scores. They determine whether a candidate can be considered for the current itinerary.

Examples:
- Attraction is inactive or unavailable.
- Attraction is closed for the entire possible visit window.
- Attraction is outside the supported trip region.
- A strict budget rule makes the attraction infeasible.
- The visit cannot fit within any available day.
- The attraction has no supported access connection where access is mandatory.

### Normalized scoring factors
Use a normalized 0–1 or 0–100 scale.

Suggested initial default weights:

| Factor | Weight | Meaning |
|---|---:|---|
| Interest match | 30% | Match between traveler interests and attraction tags |
| User priority | 15% | Must-visit or preferred place priority |
| Rating / quality | 15% | Curated rating or quality indicator where reliable |
| Budget suitability | 15% | Suitability for the trip's budget |
| Travel convenience | 10% | Convenience based on supported travel estimate |
| Travel-style match | 10% | Match with relaxed, balanced or packed pace |
| Seasonal / environment suitability | 5% | Match with verified seasonal and indoor/outdoor metadata |
| **Total** | **100%** | |

These are initial configurable defaults. The system should support a trekking-specific weight profile, but avoid making the preference model too complicated for users.

### Formula

For attraction \(a\):

\[
Score(a)=\sum_{i=1}^{m} w_i \times x_{a,i}
\]

Where:
- \(w_i\) is the normalized weight of factor \(i\).
- \(x_{a,i}\) is the normalized attraction value for factor \(i\).
- \(\sum_i w_i = 1\).

If a factor has missing or unreliable data, do not invent a score. Omit the factor for that calculation and renormalize the available weights, or use a documented neutral rule.

### Output
- Ranked attractions.
- Overall suitability score.
- Factor-level score details.
- Short explanation such as “Matches your interest in heritage and fits your available time.”

### Evaluation
Test whether the ranking changes appropriately when:
- The user changes selected interests.
- A user marks a place as must-visit.
- The budget becomes stricter.
- Travel pace changes.
- Attraction data changes.

## 7.3 Primary Algorithm 2: TSP with 2-opt Heuristic

### Purpose
Improve the order in which selected attractions are visited, using the travel cost between places.

The system first obtains a set of selected stops and a travel-cost matrix. It creates an initial route and applies 2-opt to improve that route.

### Inputs
- Selected attractions.
- Start location.
- Optional end location.
- Pairwise travel-cost matrix.
- Cost metric: supported travel time or distance.
- Any fixed-order or must-visit constraints.

### Objective

For a route with ordered nodes, minimize the total connection cost:

\[
C(R)=\sum_{i=1}^{n-1} c(r_i,r_{i+1})
\]

If the trip requires returning to the starting point, include the final return leg. Otherwise, use an open route and do not add a return leg.

### 2-opt operation

Given two non-adjacent route edges \((A,B)\) and \((C,D)\), test replacing them with \((A,C)\) and \((B,D)\), reversing the intermediate segment when appropriate.

Accept the change when it reduces the total route cost and does not violate fixed constraints.

### Practical implementation steps
1. Receive the selected attraction IDs and start/end location.
2. Build or retrieve a cost matrix.
3. Generate an initial feasible route, such as nearest-neighbor or the selected input order.
4. Iterate through valid pairs of edges.
5. Calculate the change in route cost.
6. Apply improving 2-opt swaps.
7. Repeat until a full pass produces no improvement or a configured iteration limit is reached.
8. Return the improved route and before/after cost.

### Important constraints
- TSP 2-opt optimizes a visiting sequence; it does not by itself schedule visits across multiple days.
- Do not optimize across disconnected or unsupported route segments as though all locations were directly connected.
- For multi-day itineraries, optimize within supported day/region groups or use a clearly defined route partitioning step before scheduling.
- Keep the start and end behavior explicit.
- Do not claim a mathematically guaranteed global optimum. 2-opt is a heuristic.

### Evaluation metrics
- Initial route cost.
- Optimized route cost.
- Absolute improvement.
- Percentage improvement.
- Number of 2-opt swaps.
- Execution time for the tested stop count.

\[
Improvement(\%)=\frac{InitialCost-OptimizedCost}{InitialCost}\times100
\]

If initial cost is zero, do not calculate the percentage.

## 7.4 Supporting Algorithm: Dijkstra's Shortest Path

### Purpose
Find a minimum-cost path between two nodes in the application's own weighted graph.

### Graph representation
- Nodes represent supported places, transport hubs, trailheads or curated stage locations.
- Edges represent supported connections.
- Each edge stores distance, estimated duration, transport mode, segment type and source.

### Edge weight
Allow a selected metric:
- Travel time.
- Distance.
- Another configured non-negative cost.

The default for itinerary route optimization should be travel time when reliable time data exists. Do not mix minutes and kilometers in one cost matrix.

### Implementation requirements
- Implement Dijkstra in the PHP backend for the application's curated graph.
- Use non-negative edge weights.
- Return path node IDs, total cost and edge details.
- Handle disconnected nodes and no-path results.
- Add tests with known small graphs.

### Distinction from OSRM
Dijkstra is the project's own secondary graph algorithm. OSRM is an external road-routing service that returns supported road routes and metrics. Do not claim that the project implemented OSRM's internal routing algorithm.

## 7.5 Scheduling procedure (system functionality, not a separate headline algorithm)

The scheduling procedure converts an optimized sequence into a feasible day-by-day timetable.

For each day:
1. Set the day's available start and end time.
2. Select the next planned stop.
3. Calculate travel duration from the previous stop.
4. Calculate arrival time.
5. If arrival is before opening time, decide whether waiting is acceptable.
6. Check whether the visit duration fits before closing time and daily end time.
7. Add a visit block.
8. Add a meal/rest break when required.
9. Update the remaining available time and estimated daily cost.
10. Continue until no further stop can fit.
11. Move remaining suitable stops to the next day.
12. Report any stop that cannot be scheduled within the trip.

Scheduling should be deterministic for the same input and dataset, except when a user changes an explicit preference or the external routing result changes.

## 7.6 Nearby-place filtering (supporting calculation, not a separate headline algorithm)

Use the Haversine formula only to estimate straight-line distance between coordinates for proximity filtering.

Never label Haversine distance as:
- Road distance.
- Walking distance.
- Trekking distance.
- Actual travel duration.

Use a configured proximity radius, and label results as nearby suggestions until a supported route is calculated.

## 7.7 Dynamic replanning workflow (reuses the defined algorithms)

Dynamic replanning is a workflow that reuses the primary algorithms and scheduling procedure.

Inputs:
- Active itinerary version.
- Completed stops.
- Skipped stops.
- Last manually confirmed location.
- Current or simulated time.
- Reported delay or disruption.
- Remaining trip dates and constraints.

Process:
1. Lock or preserve completed visit records.
2. Mark skipped or unavailable stops.
3. Set the new planning origin to the last manually confirmed location.
4. Calculate remaining time for the current day.
5. Retrieve eligible remaining and optional attractions.
6. Recalculate Weighted Scoring for remaining candidates if selection changes are needed.
7. Recalculate supported path costs.
8. Reapply TSP with 2-opt to the remaining eligible stops.
9. Reschedule the remaining stops.
10. Recalculate estimated remaining expenses.
11. Create a new itinerary version.
12. Show the user a before/after comparison.
13. Activate the new version only after user confirmation.

Never delete completed visits or overwrite the historical itinerary version.

---

# 8. Route, map and geographic data architecture

## 8.1 Technology responsibilities

| Technology | Responsibility | Important limitation |
|---|---|---|
| Leaflet.js | Interactive map display, markers, layers and popups | It is a map-rendering library, not a routing engine |
| OpenStreetMap | Base geographic map data and suitable tile source | Follow attribution and tile usage policy |
| OSRM | Supported road route geometry, distance and duration | Do not assume pedestrian or mountain trail coverage |
| PHP + MySQL graph | Project-owned graph used by Dijkstra | Only covers curated nodes and edges entered into the system |
| Curated trekking stages | Ordered trekking places and stage metadata | Not turn-by-turn trail navigation |

## 8.2 Segment types

Store a segment type so the backend can choose the correct routing behavior.

| Segment type | Example | Handling |
|---|---|---|
| `road_vehicle` | Kathmandu to Pokhara | OSRM road route when supported |
| `urban_walk` | Nearby city attractions | Use a verified pedestrian routing source if configured; otherwise provide a labelled estimate or no route |
| `trek_access` | Pokhara to Nayapul | Supported road routing |
| `trek_stage` | Nayapul to Ghandruk | Curated trekking stage relationship and verified stage metrics |
| `local_exploration` | Nearby viewpoint around a stop | Nearby POI discovery; route only when supported |

## 8.3 OSRM request handling

For supported road segments:
- Send origin and destination coordinates to the configured OSRM endpoint.
- Retrieve route geometry, distance and duration where available.
- Optionally use a route-table request to obtain pairwise road travel metrics for a set of places.
- Record the routing provider, profile, request time and response status.
- Cache successful results according to a configured policy.
- Handle provider errors and timeouts.

Do not claim live traffic unless a separately configured service supplies it. A public demo OSRM endpoint is for development/testing, not a production service guarantee. Follow the selected provider's usage policy and rate limits.

## 8.4 Map content

The map should show:
- Trip starting point.
- Planned stops in visit order.
- Supported road route lines.
- Transport hubs.
- Trailheads.
- Trekking villages and viewpoints.
- Overnight stops.
- Optional nearby suggestions using a visually distinct marker.
- Selected stop details.

If reliable geometry is unavailable:
- Show the place markers and ordered stage list.
- Display “Route geometry unavailable” or an equivalent clear message.
- Do not draw a misleading straight line and label it as a road or trail.

## 8.5 Nearby and along-the-way suggestions

The system can recommend:
- Attractions within a radius of the destination.
- Attractions near a planned stop.
- Attractions near a supported route corridor, if route geometry is available.

An along-the-way suggestion must be geographically grounded using the supported route geometry and a configured corridor distance. If route proximity cannot be calculated, label the place as a nearby suggestion rather than an along-the-way stop.

Optional suggestions should show:
- Approximate detour if supported.
- Estimated visit duration.
- Opening status based on stored schedule data.
- Entrance fee where known.
- Whether the suggestion fits the remaining schedule.

---

# 9. Budget and expense estimation

## 9.1 Cost categories

The system may estimate:

1. Intercity transport.
2. Local transport.
3. Entrance fees and activity fees.
4. Food allowance.
5. Accommodation allowance.
6. Trekking permit or guide/porter allowance where verified.
7. Miscellaneous allowance.

Not every category is required for every trip.

## 9.2 Transport cost assumptions

Transport cost is calculated using administrator-maintained assumptions, not booking or live fare integration.

Possible methods:
- Fixed fare per route or transport corridor.
- Cost per kilometer.
- Base fare plus per-kilometer rate.
- Per-person estimate.
- Shared-vehicle estimate divided by passenger count, only when the assumption is explicitly configured.

Store:
- Mode.
- Rate method.
- Base fare.
- Rate per kilometer.
- Minimum fare.
- Per-person or per-vehicle basis.
- Effective date.
- Source/notes.
- Active status.

If a cost cannot be estimated reliably, show “Cost unavailable” rather than inventing a number.

## 9.3 Estimated versus actual expenses

Keep estimates and actual expenses separate.

- `expense_estimates` or itinerary cost components store planned assumptions.
- `expense_records` stores amounts manually entered by the traveler.

Show:
- Estimated total.
- Actual recorded total.
- Remaining estimated amount.
- Difference between estimated and actual.
- Category-wise breakdown.

All values should use the trip's selected currency. For the initial Nepal dataset, NPR can be the default. Multi-currency conversion is optional and should not be required for the initial release.

---

# 10. Calendar, dates and occasions

## 10.1 Calendar purpose

The calendar is a date-oriented view of the itinerary. It helps the traveler understand which activities are planned on each date and whether a date contains a travel day, sightseeing day, rest day or trekking stage.

It does not create bookings or synchronize with external calendar accounts in the initial scope.

## 10.2 Calendar behavior

- Month navigation.
- Selected date state.
- Trip date-range highlight.
- Activity count or small activity indicators per date.
- Selected-day agenda.
- Activity time and duration.
- Rest-day indicator.
- Trekking stage indicator.
- Optional verified occasion/event indicator.
- Link from a calendar item to the itinerary stop details.

## 10.3 Occasion and event records

Occasions may include:
- Public holidays.
- Major cultural festivals.
- Local events.
- Seasonal events.
- User-created personal reminders, if implemented.

Each administrator-managed event should store:
- Name.
- Event type.
- Start date and end date.
- Region or destination association.
- Description.
- Source URL or source description.
- Last verified date.
- Confidence/status.
- Whether it is visible to travelers.

Do not fabricate annual dates for festivals that follow a lunar or variable calendar. Do not imply that an event is occurring unless the date and source have been verified. If data is not available, show no occasion rather than generating one.

## 10.4 Occasion effect on itinerary

In the initial implementation, occasions are informational context. They may display a note such as “Local festival recorded for this date” or “Possible public holiday; verify opening hours.”

Do not automatically close attractions or change travel times based only on an occasion record. Any actual opening-hour exception must be separately stored and verified.

---

# 11. Trip progress and demonstration mode

## 11.1 Manual progress

The system does not continuously track physical location.

The traveler can:
- Start activity.
- Complete activity.
- Skip activity.
- Report extra time spent.
- Report a delay.
- Report an attraction closure.
- Manually select current reported location.
- Add a progress note.

Label the location as “Last reported location” or “User-reported location.” Do not call it live GPS location.

## 11.2 Visit states

Suggested states:
- `planned`
- `in_progress`
- `completed`
- `skipped`
- `unavailable`

A stop can have planned start/end times and actual start/end timestamps.

## 11.3 Demo / Simulation Mode

Provide a demonstration trip so the evaluator can test dynamic replanning without travelling.

Controls:
- Set simulated date/time.
- Advance 15 minutes.
- Advance 30 minutes.
- Start visit.
- Complete visit.
- Skip stop.
- Report delay.
- Report closure.
- Change simulated reported location.
- Replan remaining itinerary.
- Reset scenario.

Simulation data must be clearly labelled and must not be confused with real visit records.

---

# 12. Complete application page inventory

The following page inventory is the intended project scope. It distinguishes public pages, traveler workspace pages, trip planning pages and administrator pages.

Not every item requires a separate top-level navigation link. Related screens should be grouped into coherent workflows.

## 12.1 Public website pages

### P-01 Landing page
Purpose: Explain the product and encourage visitors to register or explore.

Sections:
- Travel-inspired hero with Nepal destination photography.
- Clear headline explaining itinerary planning, route optimization and budget estimation.
- Primary CTA: Plan a Trip.
- Secondary CTA: Explore Destinations.
- How it works: Enter preferences → Optimize route → Schedule trip.
- Feature overview.
- Supported trip types: City, Intercity, Hiking, Trekking.
- Example itinerary preview.
- Map/route planning preview.
- FAQ.
- Full-width primary-green footer.

Do not imply booking or payment services.

### P-02 About / How It Works
- Product purpose.
- Planning workflow.
- Explanation of estimates.
- Explanation of supported routes and data limitations.
- Primary algorithms explained in plain language.

### P-03 Login
- Email and password.
- Show/hide password.
- Remember session option if supported.
- Validation and error states.
- Link to signup.
- Password reset link if implemented.

### P-04 Signup
- Full name.
- Email.
- Password.
- Confirm password.
- Terms/privacy acknowledgment.
- Validation and success state.
- Link to login.

### P-05 Privacy and Terms
- Explain account and trip data handling.
- Explain that costs are estimates.
- Explain that location updates are user-reported.
- Explain map and external routing data limitations.

## 12.2 Traveler workspace pages

### T-01 Traveler dashboard
- Personalized welcome.
- Primary “Plan a new trip” action.
- Featured upcoming or ongoing trip.
- Compact upcoming trip list.
- Recent trips.
- Saved-place preview.
- Destination discovery feature.
- Helpful planning shortcuts.

Keep the dashboard calm and uncluttered. Prioritize the next trip and primary action. Avoid an analytics-heavy admin dashboard layout.

### T-02 Explore destinations
- Search.
- Region filters.
- Destination categories.
- Image-led destination presentation.
- Featured Nepal destinations.
- Link to destination details.

### T-03 Destination details
- Destination hero image.
- Overview and location.
- Best-known attractions.
- Categories and interest tags.
- Suggested visit duration.
- Known seasonal notes.
- Map preview.
- Add destination to trip.
- Save destination.

### T-04 Attraction details
- Image and description.
- Category and tags.
- Coordinates/map preview.
- Estimated visit duration.
- Opening hours.
- Entrance fee if known.
- Data source and last-verified date.
- Save place.
- Add to trip.

### T-05 Saved places
- Saved destinations and attractions.
- Search and category filters.
- Region filters.
- Add to trip.
- Remove from saved list.
- Empty state.

### T-06 My Trips
- Upcoming.
- Ongoing.
- Completed.
- Drafts.
- Search and filters.
- Trip type and date.
- Estimated cost.
- Open trip.
- Edit.
- Duplicate.
- Delete with confirmation.

### T-07 Trip overview
- Trip title and destination.
- Date range.
- Trip type.
- Status.
- Estimated total.
- Itinerary summary.
- Quick links to Itinerary, Calendar, Map, Expenses and Progress.
- Edit trip details.

### T-08 Profile
- Name.
- Email.
- Profile image/avatar.
- Basic profile details.
- Default travel interests.
- Preferred currency.
- Save changes.

### T-09 Settings
- Account settings.
- Password change.
- Default travel preferences.
- Currency and display preferences.
- Privacy controls.
- Notification preferences only if notifications are implemented.
- Account deletion request if included in scope.

### T-10 Help / FAQ
- How to create a trip.
- How estimates work.
- How to update trip progress.
- How to replan.
- Route data limitations.
- Contact/help information if configured.

## 12.3 Trip creation and configuration pages

### C-01 Create trip: trip type and destination
- City / General.
- Intercity.
- Hiking.
- Trekking.
- Destination/region.
- Starting point.
- End point where applicable.

### C-02 Trip dates and availability
- Start date.
- End date.
- Daily start time.
- Daily end time.
- Days unavailable or rest preference.
- Calendar date picker.

### C-03 Budget and transport
- Total budget.
- Currency.
- Flexible or strict budget.
- Transport modes.
- Traveler count.
- Optional meal/accommodation allowance preferences.

### C-04 Interest selection
- Nature.
- Culture and heritage.
- History and architecture.
- Adventure and hiking.
- Food and local experiences.
- Photography and viewpoints.
- Shopping and markets.
- Religious/spiritual sites.
- Family recreation.
- Art and museums.

### C-05 Preference importance
- Interest importance.
- Budget importance.
- Convenience importance.
- Quality importance.
- User priority.
- Travel pace.
- Indoor/outdoor preference.
- Clear defaults and short explanations.

Do not expose too many sliders at once. Use simple Low / Medium / High or a limited number of importance controls.

### C-06 Trekking route selection
- Supported curated routes.
- Route overview.
- Stage sequence.
- Start/end points.
- Estimated number of stages/days.
- Available verified stage information.
- Data freshness note.

### C-07 Trekking preferences
- Experience level.
- Difficulty preference.
- Maximum walking hours.
- Preferred daily distance.
- Rest/acclimatization preference.
- Overnight preference.
- Scenic detour preference.
- Permit/season notes where known.

### C-08 Review trip inputs
- Summary of all selected details.
- Validation warnings.
- Edit previous steps.
- Generate itinerary action.

### C-09 Itinerary generation/loading state
- Clear progress stages: finding places, scoring, optimizing route, scheduling, estimating budget.
- Do not imply an AI chatbot is generating the itinerary.
- Provide recoverable error state if generation fails.

**Implemented:** a popup over the current page, not a separate page. It shows four steps (preparing, finding destinations, organizing days, optimizing routes), can be hidden or cancelled, offers Retry on failure and opens the proposal when ready.

## 12.4 Itinerary and trip management pages

### I-01 Generated itinerary overview
- Trip summary.
- Total estimated cost.
- Number of scheduled stops.
- Total estimated travel time.
- Day-by-day summary.
- Feasibility warnings.
- View calendar.
- View map.
- Edit and regenerate.

**Implemented:** a proposal shows **Activate itinerary**; the active itinerary and all saved versions are reachable from the trip page.

### I-02 Day itinerary detail
- Day number and date.
- Day title or region.
- Ordered activity timeline.
- Arrival and departure times.
- Visit duration.
- Travel leg duration and mode.
- Cost estimate.
- Meal/rest breaks.
- Map preview.
- Add/remove/reorder stop.

### I-03 Calendar view
- Monthly calendar.
- Trip range.
- Day activity indicators.
- Selected-day agenda.
- Rest days.
- Travel days.
- Trekking stages.
- Verified occasions/events.
- Link to day detail.

### I-04 Map and route view
- Interactive Leaflet map.
- Planned stop markers and order.
- Supported route lines.
- Optional nearby suggestions.
- Selected stop detail panel.
- Route segment summary.
- Data source/freshness note.
- Switch to itinerary list.

### I-05 Itinerary feasibility and explanation
- Scheduled stops.
- Unscheduled stops and reasons.
- Opening-hour conflicts.
- Daily time overflow.
- Budget warning.
- Missing route information.
- Scoring explanation.
- Route optimization before/after summary where available.

### I-06 Itinerary comparison
- Compare current and previous/generated options.
- Total route cost.
- Estimated travel time.
- Number of attractions.
- Estimated expense.
- Daily workload.
- Feasibility warnings.
- Select preferred version.

**Status:** not implemented. Versions can be opened one at a time; there is no side-by-side comparison, and generation makes one proposal rather than several options.

### I-07 Itinerary history
- Version number.
- Creation time.
- Reason for regeneration.
- Active version indicator.
- View old version.
- Compare versions.

**Implemented:** the trip page lists saved versions with their number and whether each is active, previously active, a proposal or outdated. Reason for regeneration and comparison are not shown.

### I-08 Expense overview
- Estimated total.
- Actual recorded total.
- Remaining estimate.
- Category breakdown.
- Daily breakdown.
- Estimated-versus-actual comparison.

### I-09 Add actual expense
- Date.
- Category.
- Amount.
- Currency.
- Description.
- Related stop if applicable.
- Save/cancel.

### I-10 Budget details
- Transport assumptions.
- Entrance fees.
- Food allowance.
- Accommodation allowance.
- Other estimates.
- Explanation of estimate sources.
- No booking or payment actions.

## 12.5 Trip progress and replanning pages

### R-01 Trip progress dashboard
- Current trip status.
- Current day.
- Completed stops.
- Remaining stops.
- Last reported location.
- Next planned activity.
- Progress timeline.
- Update progress action.

### R-02 Active visit
- Current activity.
- Planned start/end.
- Start visit.
- Complete visit.
- Add time spent.
- Skip activity.
- Report issue.

### R-03 Manual location update
- Search/select a known destination or attraction.
- Set as last reported location.
- Timestamp.
- Clear statement that location is user-reported.

### R-04 Report disruption
- Delay.
- Spent longer than planned.
- Attraction closed/unavailable.
- Skip attraction.
- Weather/condition concern reported by user.
- Other.
- Additional minutes.
- Optional note.
- Submit and request replan.

### R-05 Replanning result
- Summary of reported disruption.
- Completed stops preserved.
- Removed/skipped stops.
- New route order.
- Revised schedule.
- Revised estimated cost.
- Warnings and explanation.
- Accept revised itinerary.
- Keep current itinerary.

### R-06 Demo / Simulation Mode
- Select demonstration trip.
- Simulated clock.
- Advance time.
- Start/complete/skip visits.
- Report delay or closure.
- Change simulated reported location.
- Replan.
- Compare versions.
- Reset demo.

## 12.6 Admin pages

### A-01 Admin login / access control
Use the same authentication system with role-based authorization. Do not create an insecure public admin route.

### A-02 Admin dashboard
- Total users.
- Total trips.
- Itineraries generated.
- Dataset counts.
- Missing/stale data warnings.
- Recent admin activity.

### A-03 Destination management
- List/search/filter destinations.
- Create/edit/deactivate destination.
- Region, description, image, coordinates and active status.

### A-04 Attraction management
- List/search/filter.
- Create/edit/deactivate.
- Destination.
- Category.
- Tags.
- Coordinates.
- Visit duration.
- Fee.
- Rating/quality and popularity fields where sourced.
- Seasonal suitability.
- Indoor/outdoor type.
- Accessibility fields where known.
- Source and last-verified date.

### A-05 Category and tag management
- Attraction categories.
- Interest tags.
- Tag-to-attraction relationships.

### A-06 Opening hours management
- Day of week.
- Opening and closing time.
- Closed-day flag.
- Special date exceptions if verified.

### A-07 Transport mode and rate management
- Mode name.
- Rate method.
- Base fare.
- Rate per kilometer.
- Minimum fare.
- Per-person/per-vehicle basis.
- Effective dates.
- Source and notes.

### A-08 Graph node management
- Node linked to destination/attraction/transport hub.
- Node type.
- Active status.

### A-09 Graph edge management
- Origin node.
- Destination node.
- Segment type.
- Transport mode.
- Distance.
- Duration.
- Cost.
- Directionality.
- Source.
- Last verified date.
- Active status.

### A-10 Trekking route management
- Route name.
- Region.
- Start/end point.
- Difficulty.
- General description.
- Data source and verification.

### A-11 Trekking stage management
- Route.
- Stage order.
- From/to place.
- Distance.
- Walking duration.
- Elevation gain/loss.
- Overnight location.
- Rest/water point notes.
- Trail geometry reference if reliable.
- Source and verification date.

### A-12 Occasion and event management
- Event name.
- Type.
- Date range.
- Destination/region.
- Description.
- Source.
- Last verified.
- Visibility/status.

### A-13 Cost and configuration management
- Default currency.
- Meal allowance assumptions.
- Accommodation allowance assumptions.
- Miscellaneous percentage or amount.
- Scoring weight profiles.
- Default scheduling parameters.

### A-14 Reports and data quality
- Missing coordinates.
- Missing opening hours.
- Missing duration.
- Missing cost data.
- Stale verification dates.
- Unsupported route edges.
- Basic user/trip usage report.
- Algorithm evaluation results if stored.

---

# 13. UI/UX design system

## 13.1 Brand personality

The product should feel:
- Travel-oriented.
- Fresh and welcoming.
- Clear and practical.
- Confident but not corporate.
- Modern without unnecessary visual effects.
- Simple without looking empty or unfinished.

Use travel photography and meaningful visual hierarchy. Avoid generic admin-dashboard styling on traveler pages.

## 13.2 Color palette

White is the dominant background. Use green, blue and yellow as controlled accents.

| Token | Hex | Usage |
|---|---|---|
| Primary green | `#167C68` | Primary buttons, active navigation, brand |
| Deep green | `#105B4D` | Headings, footer and strong emphasis |
| Sky blue | `#3187C8` | Secondary actions, map and travel information |
| Sunshine yellow | `#F2C94C` | Small highlights, selected dates and accents |
| Pale green | `#F0F8F3` | Subtle supporting sections |
| Pale blue | `#EFF6FC` | Information surfaces |
| White | `#FFFFFF` | Main background and surfaces |
| Main text | `#26352F` | Main copy |
| Secondary text | `#68766F` | Supporting copy |
| Border | `#E4EBE6` | Dividers and form boundaries |
| Success | `#23865D` | Success state |
| Warning | `#B7791F` | Warnings |
| Error | `#C94C4C` | Errors |

Use yellow sparingly. Do not make the whole application dark or place long text on colored backgrounds.

## 13.3 Typography

Use Inter, Manrope or DM Sans. **Implemented:** Inter.
- Clear page headings.
- Card titles firmer than the text below them.
- Comfortable body text.
- Tabular numerals for cost, time and duration.
- Avoid tiny labels.
- Avoid making every text element bold.

Hierarchy comes from two things together, colour and weight:

| Role | Colour | Weight |
|---|---|---|
| Titles and headings | Heading ink `#12211a` | 680–760 |
| Item titles and key values | Heading ink `#12211a` | 600–700 |
| Descriptions and supporting text | Soft text `#516259` | 400 |

**Implemented** for trip, itinerary, Explore, place and budget views in `resources/css/typography.css`. These two colours refine Main text and Secondary text in 13.2 for those views; other pages still use the 13.2 tokens. Notices, errors and dark surfaces keep their own contrast. Some Explore and itinerary labels are still smaller than "Avoid tiny labels" intends.

## 13.4 Visual design principles

- Use large destination images when they help recognition and discovery.
- Avoid tiny thumbnails for important destinations.
- Use a mix of editorial image sections, horizontal trip cards, compact lists, timelines, maps and calendars.
- Do not put every text item inside a card.
- Avoid repeated identical rectangular cards on every page.
- Keep dashboard content deliberately limited.
- Use whitespace to establish hierarchy, not to leave the page unfinished.
- Use restrained shadows and borders.
- Use consistent corner radii rather than rounding everything excessively.
- Avoid excessive gradients, glassmorphism, decorative blobs and random illustrations.
- Do not fill admin forms with travel photography.
- Make the footer on the public landing page full-width primary green (`#167C68`) with white typography and logo.
- State a data-quality limit once, close to what it applies to. Prefer a short tag such as **Map suggestion** to a repeated paragraph. Keep required map attribution.

## 13.5 Navigation

Public website:
- Logo.
- Home.
- Destinations.
- How It Works.
- About.
- Login.
- Plan a Trip / Sign Up CTA.

Traveler workspace:
- Dashboard.
- Explore.
- My Trips.
- Saved Places.
- Expenses.
- Profile.

Within an active trip:
- Overview.
- Itinerary.
- Calendar.
- Map.
- Progress.
- Expenses.

Admin:
- Dashboard.
- Destinations.
- Attractions.
- Transport & Graph.
- Trekking Data.
- Occasions.
- Reports.
- Settings.

Desktop may use a sidebar or top navigation depending on page purpose. Mobile navigation must be compact and responsive. Do not force a fixed-width desktop sidebar onto a narrow screen.

## 13.6 Responsive behavior

Support at minimum:
- Small mobile: 320–375 CSS px.
- Standard mobile: 390–430 CSS px.
- Tablet: 768–1024 CSS px.
- Laptop: 1280–1440 CSS px.
- Large desktop: 1440 CSS px and above.
- Narrow/minimized browser and split-screen layouts.

Responsive rules:
- Use fluid widths and sensible max-widths.
- Use CSS grid/flex layouts that reflow.
- Avoid horizontal page overflow.
- Convert multi-column layouts to stacked panels when needed.
- Collapse desktop navigation into a menu/drawer.
- Keep buttons and inputs touch-friendly.
- Convert wide tables into responsive cards or horizontally scrollable contained tables.
- On mobile, calendar date selection should remain usable.
- Maps should become full-width or expandable.
- Itinerary timeline must remain readable without tiny text.
- Keep all important actions available at all supported sizes.
- Do not design a separate native mobile app. It remains the same responsive website.

---

## 13.7 Place names and addresses

**Implemented.**
- Show places the way people say them: "Kalanki, Kathmandu", not the full geocoder string.
- Shorten only for display; keep the full address and coordinates stored.
- Keep the full value in the field where the traveller edits it.
- Support Nepali and English names, and show what is available when the locality is unknown.

---

# 14. Database design

## 14.1 Database principles

Use MySQL with InnoDB and `utf8mb4`.

Design principles:
- Use primary keys and foreign keys.
- Use indexes for common filters and joins.
- Use decimal types for currency.
- Use `DATE` for trip dates and `TIME` for local schedule times.
- Use `DATETIME` or `TIMESTAMP` for recorded events.
- Store timestamps consistently and display them in the trip's local timezone.
- Store source and verification metadata for important geographic and occasion data.
- Use soft deactivation (`is_active`) for reference data where historical trips may depend on it.
- Keep estimated costs separate from actual expense records.
- Keep itinerary versions immutable after activation except for explicit correction workflows.
- Use transactions when creating or activating itinerary versions.
- Do not store payment or booking data because those features are out of scope.

## 14.2 Entity relationship overview

Main relationships:

- One user has many trips.
- One user has one or more saved places.
- One trip has one trip preference record and many preference selections.
- One trip has many itinerary versions.
- One itinerary version has many itinerary days.
- One itinerary day has many ordered itinerary stops.
- Each stop references an attraction or a curated stage/place record where appropriate.
- One stop can have one or more visit/progress records over its lifecycle.
- One trip has many disruptions and expense records.
- One destination has many attractions.
- Attractions can have many categories/tags through junction tables.
- One attraction has many opening-hour records.
- Graph nodes connect through graph edges.
- A trekking route has many ordered stages.
- A stage references from/to places and optional overnight locations.
- A destination may have many occasions/events.
- Administrators create and update reference data.

**Implemented schema:** the tables below are the design specification, and several columns and values differ in the code (for example `trips.status` is `draft`, `planned` or `completed`, trips carry an `input_revision`, and `generation_runs` records each generation). Migrations and [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md#trip-and-itinerary-tables-as-implemented) are authoritative.

## 14.3 Core tables

The following schema is a practical relational design. Field sizes can be adjusted during implementation, but keep the relationships and responsibilities.

### 1. `users`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK, auto increment |
| full_name | VARCHAR(120) | Required |
| email | VARCHAR(190) | Required, unique |
| password_hash | VARCHAR(255) | Required |
| role | ENUM('traveler','admin') | Default traveler |
| profile_image | VARCHAR(255) | Nullable |
| phone | VARCHAR(30) | Nullable |
| preferred_currency | CHAR(3) | Default NPR |
| is_active | TINYINT(1) | Default 1 |
| email_verified_at | DATETIME | Nullable |
| created_at | DATETIME | Required |
| updated_at | DATETIME | Required |

Indexes: unique email, role, is_active.

### 2. `user_preferences`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| user_id | BIGINT UNSIGNED | FK users.id, unique |
| default_travel_pace | ENUM('relaxed','balanced','packed') | Default balanced |
| default_transport_mode_id | BIGINT UNSIGNED | Nullable FK |
| default_currency | CHAR(3) | Default NPR |
| indoor_outdoor_preference | ENUM('indoor','outdoor','mixed') | Nullable |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 3. `destinations`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| parent_id | BIGINT UNSIGNED | Nullable self-FK for hierarchy |
| name | VARCHAR(160) | Required |
| slug | VARCHAR(180) | Unique |
| destination_type | ENUM('country','province','district','city','region','locality') | |
| country_code | CHAR(2) | Default NP |
| province | VARCHAR(100) | Nullable |
| district | VARCHAR(100) | Nullable |
| description | TEXT | Nullable |
| hero_image | VARCHAR(255) | Nullable |
| latitude | DECIMAL(10,7) | Nullable |
| longitude | DECIMAL(10,7) | Nullable |
| best_season_notes | TEXT | Nullable |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |
| is_active | TINYINT(1) | Default 1 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

Indexes: parent_id, destination_type, province, district, is_active.

### 4. `attraction_categories`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | Unique |
| slug | VARCHAR(120) | Unique |
| description | VARCHAR(500) | Nullable |
| is_active | TINYINT(1) | Default 1 |

### 5. `interest_tags`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | Unique |
| slug | VARCHAR(120) | Unique |
| description | VARCHAR(500) | Nullable |
| is_active | TINYINT(1) | Default 1 |

### 6. `attractions`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| destination_id | BIGINT UNSIGNED | FK destinations.id |
| category_id | BIGINT UNSIGNED | FK attraction_categories.id |
| name | VARCHAR(180) | Required |
| slug | VARCHAR(200) | Unique |
| description | TEXT | Nullable |
| place_type | ENUM('attraction','viewpoint','village','cultural_site','trailhead','rest_point','accommodation','transport_hub','food_area','other') | |
| latitude | DECIMAL(10,7) | Nullable |
| longitude | DECIMAL(10,7) | Nullable |
| estimated_visit_minutes | SMALLINT UNSIGNED | Nullable |
| entrance_fee | DECIMAL(10,2) | Nullable |
| fee_currency | CHAR(3) | Default NPR |
| quality_score | DECIMAL(5,2) | Nullable, normalized or documented scale |
| popularity_score | DECIMAL(5,2) | Nullable, documented scale |
| indoor_outdoor | ENUM('indoor','outdoor','mixed','unknown') | Default unknown |
| difficulty_level | ENUM('easy','moderate','hard','unknown') | Default unknown |
| accessibility_notes | TEXT | Nullable |
| seasonal_notes | TEXT | Nullable |
| image_path | VARCHAR(255) | Nullable |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |
| is_active | TINYINT(1) | Default 1 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

Indexes: destination_id, category_id, place_type, is_active, latitude/longitude.

### 7. `attraction_tags`

| Field | Type | Constraints / purpose |
|---|---|---|
| attraction_id | BIGINT UNSIGNED | FK attractions.id |
| tag_id | BIGINT UNSIGNED | FK interest_tags.id |

Composite primary key: `(attraction_id, tag_id)`.

### 8. `attraction_opening_hours`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| attraction_id | BIGINT UNSIGNED | FK attractions.id |
| day_of_week | TINYINT UNSIGNED | 1–7, documented convention |
| opens_at | TIME | Nullable |
| closes_at | TIME | Nullable |
| is_closed | TINYINT(1) | Default 0 |
| notes | VARCHAR(255) | Nullable |

Unique key: `(attraction_id, day_of_week)`.

### 9. `attraction_date_exceptions`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| attraction_id | BIGINT UNSIGNED | FK attractions.id |
| exception_date | DATE | |
| is_closed | TINYINT(1) | |
| opens_at | TIME | Nullable |
| closes_at | TIME | Nullable |
| reason | VARCHAR(255) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| verified_at | DATE | Nullable |

Unique key: `(attraction_id, exception_date)`.

### 10. `transport_modes`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | Unique |
| mode_code | VARCHAR(50) | Unique |
| description | VARCHAR(255) | Nullable |
| is_active | TINYINT(1) | Default 1 |

Examples: bus, taxi, private_vehicle, ride_sharing, walking.

### 11. `transport_rates`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| transport_mode_id | BIGINT UNSIGNED | FK transport_modes.id |
| destination_id | BIGINT UNSIGNED | Nullable FK destinations.id |
| rate_method | ENUM('fixed','per_km','base_plus_per_km','per_person') | |
| base_fare | DECIMAL(10,2) | Default 0 |
| rate_per_km | DECIMAL(10,2) | Default 0 |
| minimum_fare | DECIMAL(10,2) | Nullable |
| currency | CHAR(3) | Default NPR |
| effective_from | DATE | Nullable |
| effective_to | DATE | Nullable |
| source_notes | TEXT | Nullable |
| is_active | TINYINT(1) | Default 1 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 12. `graph_nodes`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| destination_id | BIGINT UNSIGNED | Nullable FK destinations.id |
| node_name | VARCHAR(180) | Required |
| node_type | ENUM('attraction','transport_hub','trailhead','village','viewpoint','other') | |
| latitude | DECIMAL(10,7) | Nullable |
| longitude | DECIMAL(10,7) | Nullable |
| is_active | TINYINT(1) | Default 1 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 13. `graph_edges`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| from_node_id | BIGINT UNSIGNED | FK graph_nodes.id |
| to_node_id | BIGINT UNSIGNED | FK graph_nodes.id |
| transport_mode_id | BIGINT UNSIGNED | Nullable FK transport_modes.id |
| segment_type | ENUM('road_vehicle','urban_walk','trek_access','trek_stage','local_exploration') | |
| distance_km | DECIMAL(10,3) | Nullable |
| duration_minutes | DECIMAL(10,2) | Nullable |
| estimated_cost | DECIMAL(10,2) | Nullable |
| currency | CHAR(3) | Default NPR |
| is_bidirectional | TINYINT(1) | Default 1 |
| geometry_json | LONGTEXT | Nullable; only verified geometry |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |
| is_active | TINYINT(1) | Default 1 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

Indexes: from_node_id, to_node_id, segment_type, is_active.

### 14. `trips`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| user_id | BIGINT UNSIGNED | FK users.id |
| title | VARCHAR(180) | Required |
| trip_type | ENUM('city','intercity','hiking','trekking') | |
| destination_id | BIGINT UNSIGNED | Nullable FK destinations.id |
| start_location_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| start_location_text | VARCHAR(180) | Required when no linked place |
| end_location_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| start_date | DATE | Required |
| end_date | DATE | Required |
| daily_start_time | TIME | Default 08:00 |
| daily_end_time | TIME | Default 18:00 |
| traveler_count | SMALLINT UNSIGNED | Default 1 |
| budget_amount | DECIMAL(12,2) | Nullable |
| budget_currency | CHAR(3) | Default NPR |
| budget_flexibility | ENUM('strict','flexible') | Default flexible |
| travel_pace | ENUM('relaxed','balanced','packed') | Default balanced |
| status | ENUM('draft','planned','ongoing','completed','cancelled') | Default draft |
| notes | TEXT | Nullable |
| created_at | DATETIME | |
| updated_at | DATETIME | |
| deleted_at | DATETIME | Nullable soft delete |

Indexes: user_id, destination_id, start_date, status, trip_type.

### 15. `trip_preferences`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id, unique |
| max_daily_travel_minutes | SMALLINT UNSIGNED | Nullable |
| indoor_outdoor_preference | ENUM('indoor','outdoor','mixed') | Default mixed |
| max_travel_between_stops_minutes | SMALLINT UNSIGNED | Nullable |
| include_meal_breaks | TINYINT(1) | Default 1 |
| include_rest_breaks | TINYINT(1) | Default 1 |
| preferred_transport_notes | VARCHAR(500) | Nullable |
| trekking_experience | ENUM('beginner','intermediate','experienced') | Nullable |
| trekking_difficulty | ENUM('easy','moderate','hard') | Nullable |
| max_walking_hours_per_day | DECIMAL(4,2) | Nullable |
| max_daily_distance_km | DECIMAL(6,2) | Nullable |
| rest_acclimatization_preference | VARCHAR(100) | Nullable |
| scenic_detours | TINYINT(1) | Default 0 |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 16. `trip_transport_modes`

| Field | Type | Constraints / purpose |
|---|---|---|
| trip_id | BIGINT UNSIGNED | FK trips.id |
| transport_mode_id | BIGINT UNSIGNED | FK transport_modes.id |

Composite primary key: `(trip_id, transport_mode_id)`.

### 17. `trip_interests`

| Field | Type | Constraints / purpose |
|---|---|---|
| trip_id | BIGINT UNSIGNED | FK trips.id |
| tag_id | BIGINT UNSIGNED | FK interest_tags.id |
| importance_weight | DECIMAL(6,4) | Nullable |
| preference_level | ENUM('low','medium','high') | Nullable |

Composite primary key: `(trip_id, tag_id)`.

### 18. `trip_attraction_preferences`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id |
| attraction_id | BIGINT UNSIGNED | FK attractions.id |
| preference_type | ENUM('must_visit','preferred','excluded') | |
| notes | VARCHAR(255) | Nullable |

Unique key: `(trip_id, attraction_id)`.

### 19. `itinerary_versions`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id |
| version_number | INT UNSIGNED | Required |
| version_reason | ENUM('initial','manual_edit','replan','regenerated','demo') | |
| status | ENUM('draft','active','superseded') | Default draft |
| total_estimated_cost | DECIMAL(12,2) | Nullable |
| currency | CHAR(3) | Default NPR |
| total_travel_minutes | INT UNSIGNED | Nullable |
| total_distance_km | DECIMAL(10,2) | Nullable |
| algorithm_summary_json | JSON | Nullable |
| feasibility_summary | TEXT | Nullable |
| created_by_user_id | BIGINT UNSIGNED | FK users.id |
| created_at | DATETIME | |

Unique key: `(trip_id, version_number)`.

### 20. `itinerary_days`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| itinerary_version_id | BIGINT UNSIGNED | FK itinerary_versions.id |
| day_number | SMALLINT UNSIGNED | |
| itinerary_date | DATE | |
| day_type | ENUM('travel','sightseeing','rest','trek_stage','mixed') | |
| title | VARCHAR(180) | Nullable |
| start_time | TIME | Nullable |
| end_time | TIME | Nullable |
| estimated_cost | DECIMAL(10,2) | Nullable |
| notes | TEXT | Nullable |

Unique key: `(itinerary_version_id, day_number)` and index itinerary_date.

### 21. `itinerary_stops`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| itinerary_day_id | BIGINT UNSIGNED | FK itinerary_days.id |
| attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| trekking_stage_id | BIGINT UNSIGNED | Nullable FK trekking_stages.id |
| stop_order | SMALLINT UNSIGNED | |
| stop_type | ENUM('attraction','meal','rest','transport','overnight','trek_stage','custom') | |
| title_override | VARCHAR(180) | Nullable |
| planned_arrival | DATETIME | Nullable |
| planned_departure | DATETIME | Nullable |
| visit_duration_minutes | SMALLINT UNSIGNED | Nullable |
| travel_from_previous_minutes | DECIMAL(8,2) | Nullable |
| travel_distance_from_previous_km | DECIMAL(10,3) | Nullable |
| transport_mode_id | BIGINT UNSIGNED | Nullable FK transport_modes.id |
| estimated_cost | DECIMAL(10,2) | Nullable |
| status | ENUM('planned','in_progress','completed','skipped','unavailable') | Default planned |
| is_optional | TINYINT(1) | Default 0 |
| notes | TEXT | Nullable |
| created_at | DATETIME | |
| updated_at | DATETIME | |

Index: itinerary_day_id, stop_order, attraction_id.

### 22. `itinerary_route_segments`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| itinerary_version_id | BIGINT UNSIGNED | FK itinerary_versions.id |
| from_stop_id | BIGINT UNSIGNED | FK itinerary_stops.id |
| to_stop_id | BIGINT UNSIGNED | FK itinerary_stops.id |
| segment_type | ENUM('road_vehicle','urban_walk','trek_access','trek_stage','local_exploration') | |
| distance_km | DECIMAL(10,3) | Nullable |
| duration_minutes | DECIMAL(8,2) | Nullable |
| estimated_cost | DECIMAL(10,2) | Nullable |
| geometry_json | LONGTEXT | Nullable |
| routing_provider | VARCHAR(100) | Nullable |
| routing_profile | VARCHAR(100) | Nullable |
| retrieved_at | DATETIME | Nullable |
| route_status | ENUM('available','estimated','unavailable','stale') | |
| notes | VARCHAR(500) | Nullable |

### 23. `visit_records`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| itinerary_stop_id | BIGINT UNSIGNED | FK itinerary_stops.id |
| user_id | BIGINT UNSIGNED | FK users.id |
| action_type | ENUM('started','completed','skipped','location_updated','time_corrected') | |
| actual_start_at | DATETIME | Nullable |
| actual_end_at | DATETIME | Nullable |
| actual_duration_minutes | INT UNSIGNED | Nullable |
| reported_location_at_action | VARCHAR(180) | Nullable |
| user_note | TEXT | Nullable |
| is_simulated | TINYINT(1) | Default 0 |
| created_at | DATETIME | |

### 24. `trip_disruptions`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id |
| itinerary_version_id | BIGINT UNSIGNED | FK itinerary_versions.id |
| reported_by_user_id | BIGINT UNSIGNED | FK users.id |
| disruption_type | ENUM('delay','extra_visit_time','closure','skip','weather_concern','transport_issue','other') | |
| affected_stop_id | BIGINT UNSIGNED | Nullable FK itinerary_stops.id |
| delay_minutes | INT UNSIGNED | Nullable |
| reported_at | DATETIME | |
| reported_location_text | VARCHAR(180) | Nullable |
| description | TEXT | Nullable |
| is_simulated | TINYINT(1) | Default 0 |

### 25. `expense_estimates`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| itinerary_version_id | BIGINT UNSIGNED | FK itinerary_versions.id |
| itinerary_day_id | BIGINT UNSIGNED | Nullable FK itinerary_days.id |
| category | ENUM('intercity_transport','local_transport','entrance_fee','activity','food','accommodation','permit','guide','miscellaneous') | |
| description | VARCHAR(255) | Nullable |
| quantity | DECIMAL(10,2) | Default 1 |
| unit_cost | DECIMAL(10,2) | |
| total_cost | DECIMAL(12,2) | |
| currency | CHAR(3) | Default NPR |
| estimate_source | VARCHAR(180) | Nullable |
| is_assumption | TINYINT(1) | Default 0 |
| created_at | DATETIME | |

### 26. `expense_records`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id |
| user_id | BIGINT UNSIGNED | FK users.id |
| itinerary_stop_id | BIGINT UNSIGNED | Nullable FK itinerary_stops.id |
| expense_date | DATE | |
| category | ENUM('transport','food','accommodation','entrance_fee','activity','permit','guide','miscellaneous') | |
| description | VARCHAR(255) | Nullable |
| amount | DECIMAL(12,2) | |
| currency | CHAR(3) | Default NPR |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 27. `saved_places`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| user_id | BIGINT UNSIGNED | FK users.id |
| attraction_id | BIGINT UNSIGNED | FK attractions.id |
| created_at | DATETIME | |

Unique key: `(user_id, attraction_id)`.

### 28. `transport_rates` and 29. `occasion_events`
The transport table is defined above. The occasions table is:

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| destination_id | BIGINT UNSIGNED | Nullable FK destinations.id |
| name | VARCHAR(180) | Required |
| event_type | ENUM('public_holiday','festival','local_event','seasonal_event','personal_reminder') | |
| start_date | DATE | |
| end_date | DATE | |
| description | TEXT | Nullable |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |
| confidence_status | ENUM('verified','needs_review','unverified') | Default needs_review |
| is_visible | TINYINT(1) | Default 1 |
| created_by_user_id | BIGINT UNSIGNED | Nullable FK users.id |
| created_at | DATETIME | |
| updated_at | DATETIME | |

### 30. `trekking_routes`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| destination_id | BIGINT UNSIGNED | Nullable FK destinations.id |
| name | VARCHAR(180) | Required |
| slug | VARCHAR(200) | Unique |
| description | TEXT | Nullable |
| start_attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| end_attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| difficulty | ENUM('easy','moderate','hard','unknown') | |
| typical_days | SMALLINT UNSIGNED | Nullable |
| season_notes | TEXT | Nullable |
| permit_notes | TEXT | Nullable |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |
| is_active | TINYINT(1) | Default 1 |

### 31. `trekking_stages`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trekking_route_id | BIGINT UNSIGNED | FK trekking_routes.id |
| stage_order | SMALLINT UNSIGNED | |
| from_attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| to_attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| overnight_attraction_id | BIGINT UNSIGNED | Nullable FK attractions.id |
| distance_km | DECIMAL(8,2) | Nullable |
| walking_duration_minutes | INT UNSIGNED | Nullable |
| elevation_gain_m | INT | Nullable |
| elevation_loss_m | INT | Nullable |
| difficulty | ENUM('easy','moderate','hard','unknown') | |
| rest_notes | TEXT | Nullable |
| water_notes | TEXT | Nullable |
| geometry_json | LONGTEXT | Nullable, only reliable geometry |
| source_name | VARCHAR(180) | Nullable |
| source_url | VARCHAR(500) | Nullable |
| last_verified_at | DATE | Nullable |

Unique key: `(trekking_route_id, stage_order)`.

### 32. `algorithm_runs`

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| trip_id | BIGINT UNSIGNED | FK trips.id |
| itinerary_version_id | BIGINT UNSIGNED | Nullable FK itinerary_versions.id |
| algorithm_name | ENUM('weighted_scoring','tsp_2opt','dijkstra','scheduler','replanning') | |
| input_summary_json | JSON | Nullable |
| output_summary_json | JSON | Nullable |
| initial_cost | DECIMAL(12,3) | Nullable |
| final_cost | DECIMAL(12,3) | Nullable |
| execution_time_ms | INT UNSIGNED | Nullable |
| iterations_or_swaps | INT UNSIGNED | Nullable |
| status | ENUM('success','failed','partial') | |
| created_at | DATETIME | |

This table supports algorithm evaluation and project demonstration. Do not store sensitive raw data unnecessarily.

### 33. `admin_activity_logs` (recommended)

| Field | Type | Constraints / purpose |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| admin_user_id | BIGINT UNSIGNED | FK users.id |
| action | VARCHAR(100) | |
| entity_type | VARCHAR(100) | |
| entity_id | BIGINT UNSIGNED | Nullable |
| description | TEXT | Nullable |
| created_at | DATETIME | |

## 14.4 Database integrity rules

- A trip's `end_date` must not be earlier than its `start_date`.
- A trip must belong to one user.
- An itinerary version must belong to one trip.
- Only one itinerary version should be active per trip.
- Day numbers must be unique within a version.
- Stop order must be unique within a day.
- A stop should reference an attraction or trekking stage when it is not a custom stop.
- A completed visit must not be silently reset by replanning.
- A saved place must be unique per user and attraction.
- Graph edges must reference valid nodes.
- Graph edge weights used by Dijkstra must be non-negative.
- Trekking stage order must be unique within its route.
- Currency values must be stored with a currency code.
- Use database transactions when creating and activating a new itinerary version.

## 14.5 Important indexes

At minimum:
- `users(email)` unique.
- `trips(user_id, status, start_date)`.
- `destinations(parent_id, is_active)`.
- `attractions(destination_id, category_id, is_active)`.
- `attractions(latitude, longitude)` where supported and useful.
- `itinerary_versions(trip_id, version_number)` unique.
- `itinerary_days(itinerary_version_id, itinerary_date)`.
- `itinerary_stops(itinerary_day_id, stop_order)`.
- `graph_edges(from_node_id, to_node_id, is_active)`.
- `saved_places(user_id, attraction_id)` unique.
- `expense_records(trip_id, expense_date)`.
- `occasion_events(start_date, end_date, destination_id)`.
- `trekking_stages(trekking_route_id, stage_order)` unique.

---

# 15. Backend architecture and code organization

## 15.1 Recommended stack

| Layer | Technology | Responsibility |
|---|---|---|
| Frontend | HTML5, CSS3, JavaScript | Responsive user interface |
| UI framework | Bootstrap or Tailwind CSS, choose one consistently | Layout and reusable styles |
| Backend | PHP | Business logic, authentication and algorithms |
| Database | MySQL | Application data |
| Map | Leaflet.js | Map display and markers |
| Geographic data | OpenStreetMap | Base map data/tiles subject to terms |
| Road routing | OSRM | Supported road route metrics and geometry |
| PDF | PHP PDF library or browser print-to-PDF | Itinerary export |
| Development | XAMPP/Laragon or equivalent | Local development |

Use the framework already approved or established in the project. If Laravel is selected, use Laravel conventions for routes, controllers, models, migrations, validation and authorization. If plain PHP is selected, maintain a clear MVC-like separation. Do not mix two architectures inconsistently.

## 15.2 Suggested modules

- Authentication Module.
- User Profile Module.
- Destination Module.
- Attraction Module.
- Saved Places Module.
- Trip Management Module.
- Preference Module.
- Weighted Scoring Module.
- Graph Module.
- Dijkstra Module.
- OSRM Routing Adapter.
- TSP 2-opt Route Optimization Module.
- Itinerary Scheduling Module.
- Calendar and Occasion Module.
- Expense Estimation Module.
- Actual Expense Module.
- Trip Progress Module.
- Dynamic Replanning Module.
- Trekking Route Module.
- Admin Management Module.
- Reporting and Data Quality Module.
- PDF Export Module.

## 15.3 Suggested service separation

Keep algorithm code independent of controllers and page templates.

Example service responsibilities:
- `AttractionScoringService`: normalize factors, calculate weights and rank attractions.
- `GraphService`: load supported nodes and edges.
- `DijkstraService`: calculate graph shortest paths.
- `RoutingService`: call OSRM for supported road segments and normalize results.
- `RouteOptimizationService`: build initial route and apply 2-opt.
- `ItinerarySchedulingService`: assign ordered stops to days and times.
- `CostEstimationService`: calculate estimated expenses.
- `TripProgressService`: record manual visit actions.
- `ReplanningService`: preserve completed work and create revised versions.
- `CalendarService`: retrieve trip days and verified events.
- `TrekkingService`: retrieve supported route stages and stage details.

## 15.4 Example project structure

For a Laravel implementation:

```text
app/
  Http/
    Controllers/
      Auth/
      Traveler/
      Admin/
  Models/
  Services/
    AttractionScoringService.php
    DijkstraService.php
    RouteOptimizationService.php
    ItinerarySchedulingService.php
    CostEstimationService.php
    ReplanningService.php
    RoutingService.php
    CalendarService.php
    TrekkingService.php
  Policies/
  Validators/

database/
  migrations/
  seeders/

resources/
  views/
    layouts/
    public/
    auth/
    traveler/
    trips/
    itinerary/
    calendar/
    expenses/
    admin/
  css/
  js/

routes/
  web.php
  api.php

tests/
  Feature/
  Unit/
```

For plain PHP, retain equivalent folders for controllers, models/repositories, services, views, routes and tests.

---

# 16. API / route behavior outline

If using Laravel or a JSON-based backend, use clear route groups and authorization middleware.

**Implemented:** Laravel, with traveller routes under `/app`. The table below is an outline; `routes/web.php` is authoritative.

Example endpoint inventory:

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/register` | Register user |
| POST | `/login` | Authenticate |
| POST | `/logout` | End session |
| GET | `/destinations` | Browse destinations |
| GET | `/destinations/{id}` | Destination detail |
| GET | `/attractions` | Search/filter attractions |
| GET | `/attractions/{id}` | Attraction detail |
| POST | `/saved-places` | Save place |
| DELETE | `/saved-places/{id}` | Remove saved place |
| GET | `/trips` | User trips |
| POST | `/trips` | Create trip |
| GET | `/trips/{id}` | Trip overview |
| PUT | `/trips/{id}` | Update trip |
| POST | `/trips/{id}/generate` | Generate itinerary |
| GET | `/trips/{id}/calendar` | Calendar data |
| GET | `/trips/{id}/map` | Map/route data |
| POST | `/trips/{id}/progress` | Record progress |
| POST | `/trips/{id}/disruptions` | Report disruption |
| POST | `/trips/{id}/replan` | Generate revised version |
| GET | `/trips/{id}/expenses` | Expense overview |
| POST | `/trips/{id}/expenses` | Add actual expense |
| GET | `/trips/{id}/versions` | Itinerary history |
| GET | `/admin/destinations` | Admin destination management |
| GET | `/admin/attractions` | Admin attraction management |
| GET | `/admin/graph` | Admin graph management |
| GET | `/admin/trekking-routes` | Admin trekking data |
| GET | `/admin/occasions` | Admin occasion management |

All trip endpoints must verify that the authenticated user owns the trip, unless the user is an authorized administrator.

---

# 17. Data seeding and initial dataset

The project should use a small but meaningful curated dataset rather than attempting to collect all tourism data in Nepal.

## 17.1 Recommended initial coverage

General travel:
- Kathmandu.
- Patan.
- Bhaktapur.
- Pokhara.

Selected optional demonstration destinations:
- Chitwan.
- Bandipur.
- Nagarkot.

Trekking:
- One or two selected trekking examples with verified ordered stages, such as a manageable Annapurna foothills example.

## 17.2 Minimum dataset fields

Every attraction should have:
- Name.
- Destination.
- Category.
- Coordinates where available.
- Short description.
- Estimated visit duration.
- Interest tags.
- Entrance fee if known.
- Opening hours if relevant.
- Source.
- Last verified date.

Every graph edge should have:
- From node.
- To node.
- Segment type.
- Distance and/or duration.
- Transport mode where applicable.
- Source and last verified date.

Every trekking stage should have:
- Route.
- Stage order.
- From and to place.
- Approximate distance and walking duration if verified.
- Elevation gain/loss if verified.
- Overnight point where relevant.
- Source and last verified date.

## 17.3 Data quality labels

Use:
- Verified.
- Needs review.
- Estimated.
- Unavailable.

Do not invent ratings, opening hours, route distances, accommodation availability, event dates or permit requirements. If the project uses demonstration values, label them as sample/demo data.

---

# 18. Testing and evaluation strategy

## 18.1 Functional test groups

- Registration and login.
- Role-based authorization.
- Destination search and filtering.
- Attraction detail and saved places.
- Trip creation and validation.
- Preference saving.
- Itinerary generation.
- Calendar rendering and date selection.
- Route/map display.
- Expense estimation.
- Actual expense recording.
- Manual progress.
- Disruption reporting.
- Dynamic replanning.
- Itinerary version comparison.
- Admin CRUD.
- Responsive behavior.

## 18.2 Primary algorithm tests

### Weighted Scoring tests
- Interest match changes ranking.
- Must-visit priority affects score as designed.
- Budget suitability changes when budget changes.
- Missing data is handled without invented values.
- Weights are normalized.
- Hard constraints exclude infeasible candidates before ranking.

### TSP 2-opt tests
- A known inefficient route is improved.
- A route with no possible improvement remains unchanged.
- Start/end conditions are preserved.
- The route contains every required selected stop exactly once.
- The optimized route cost is not higher than the initial route when only improving swaps are accepted.
- Execution time is recorded for different stop counts.

## 18.3 Secondary algorithm tests

Dijkstra:
- Shortest known path is returned.
- Disconnected graph returns no path.
- Zero-weight edge is handled if allowed.
- Negative weights are rejected.
- Different edge metrics are not mixed.

Scheduling:
- Opening-hour constraints are respected.
- Travel time is included.
- Visit duration is included.
- Daily end time is not exceeded.
- Unschedulable stops are reported.
- Meal/rest breaks are included according to settings.

## 18.4 Dynamic replanning tests

Scenario:
- Traveler completes the first attraction.
- Traveler reports spending 45 extra minutes.
- System preserves the completed attraction.
- System uses the last reported location.
- Remaining stops are re-evaluated and reordered.
- New arrival/departure times are calculated.
- New estimated cost is calculated.
- New itinerary version is created.
- Previous version remains available for comparison.

Additional cases:
- Attraction closure.
- User skips a stop.
- Transport delay.
- User changes reported location.
- No feasible remaining schedule.

## 18.5 Calendar tests

- Month navigation works.
- Trip date range is highlighted.
- Activities appear on the correct dates.
- Selecting a date loads its agenda.
- Rest days and trekking stages are distinguishable.
- Events are shown only when stored and visible.
- Unverified events are clearly labelled or hidden from normal traveler view.

## 18.6 Map and routing tests

- Valid coordinates display correct markers.
- Planned stop order is visible.
- Optional suggestions look different from planned stops.
- OSRM-supported road routes return geometry and metrics.
- Failed route requests show an unavailable state.
- Stale results are labelled.
- Trekking sequence is displayed without fabricated trail geometry.
- Mobile map controls remain usable.

## 18.7 Responsive test widths

At minimum test:
- 320 px.
- 375 px.
- 390 px.
- 430 px.
- 768 px.
- 1024 px.
- 1280 px.
- 1440 px.
- 1920 px.

Check:
- No horizontal page overflow.
- Navigation adapts.
- Forms remain usable.
- Tables remain readable.
- Calendar remains usable.
- Map remains interactive.
- Itinerary timeline remains readable.
- Primary actions remain reachable.

## 18.8 Evaluation metrics for the report

Measure:
- Attraction ranking behavior under different preferences.
- Initial route cost versus 2-opt optimized route cost.
- Percentage route-cost improvement.
- 2-opt execution time for selected stop counts.
- Dijkstra path correctness on test graphs.
- Number of scheduled attractions.
- Number of unscheduled attractions and reasons.
- Schedule feasibility.
- Estimated budget and category totals.
- Replanning result after a controlled disruption.

Do not claim performance or accuracy without measured test results.

---

# 19. Waterfall implementation plan

The proposal specifies the Waterfall methodology. Follow its phases and produce a clear deliverable for each phase.

## Phase 1: Requirement Analysis
- Finalize functional and non-functional requirements.
- Confirm scope boundaries.
- Confirm trip types.
- Confirm two primary algorithms.
- Confirm database entities.
- Confirm initial dataset scope.

Deliverables:
- SRS.
- Use cases.
- Requirement traceability list.

## Phase 2: System Design
- Architecture.
- DFD/context diagram.
- ER diagram.
- Database schema.
- UI wireframes.
- Algorithm flowcharts and pseudocode.
- Route and map data design.

Deliverables:
- System design document.
- ERD.
- DFD.
- UI screen inventory.
- Algorithm design.

## Phase 3: Implementation
Recommended order:

1. Project setup and database.
2. Authentication and role access.
3. Destination and attraction CRUD.
4. Discovery and saved places.
5. Trip creation and preferences.
6. Weighted Scoring implementation.
7. Graph data and Dijkstra support.
8. OSRM routing adapter for supported road segments.
9. TSP 2-opt implementation.
10. Scheduling procedure.
11. Itinerary display and editing.
12. Calendar and occasion display.
13. Expense estimation and actual expenses.
14. Manual progress.
15. Dynamic replanning and versioning.
16. Admin reports and data quality.
17. Responsive refinement and export.

Deliverables:
- Working application modules.
- Database and seed data.
- Algorithm implementations.

## Phase 4: Testing
- Unit tests for algorithms.
- Integration tests for itinerary generation.
- Functional tests.
- Responsive tests.
- Dynamic replanning scenarios.
- Security and role-access checks.

Deliverables:
- Test cases.
- Test results.
- Defect log.
- Algorithm evaluation results.

## Phase 5: Evaluation and Documentation
- Compare initial and optimized route costs.
- Evaluate itinerary feasibility.
- Evaluate replanning behavior.
- Document limitations.
- Prepare screenshots and defense demonstration.

Deliverables:
- Final report.
- User guide.
- Test/evaluation chapter.
- Final presentation.

---

# 20. Prioritized development scope

To keep the project achievable, implement in priority order.

## Must-have for a defensible project
- Authentication and roles.
- Destination and attraction dataset.
- Trip creation and preferences.
- Weighted Scoring.
- TSP with 2-opt.
- Day/time scheduling.
- Estimated transport and activity costs.
- Itinerary display and editing.
- Calendar view.
- Map display for supported locations.
- Manual progress.
- Dynamic replanning with version history.
- Admin CRUD for essential reference data.

## Strong supporting features
- Dijkstra on curated graph.
- Trekking route/stage workflow.
- Verified occasions.
- Actual expense recording.
- Itinerary comparison.
- Demo/simulation mode.
- PDF export.
- Data quality report.

## Future enhancements only
- External calendar synchronization.
- Live weather integration.
- Live traffic integration.
- More extensive route providers.
- Offline map support.
- Full national destination coverage.
- Mobile native application.
- Collaborative trip planning.
- Booking and payment integrations (not part of this project unless the project scope is formally changed).

---

# 21. Acceptance criteria for the complete system

The project is ready for final evaluation when:

1. A traveler can register, log in and manage a profile.
2. A traveler can browse the curated destination and attraction dataset.
3. A traveler can create a city or trekking trip with dates, budget, interests and availability.
4. Weighted Scoring ranks attractions and provides understandable reasons.
5. TSP with 2-opt improves or retains the initial route cost for a valid test case.
6. Dijkstra returns correct paths on the application's supported graph.
7. The scheduler creates day-and-time plans while respecting configured constraints or clearly reports infeasibility.
8. The system calculates estimated trip expenses and labels them as estimates.
9. The calendar shows itinerary activities on their planned dates and displays only stored occasions.
10. The map displays supported stops and route information without fabricated geometry.
11. The traveler can manually record progress without mandatory GPS.
12. The traveler can report a disruption and receive a revised itinerary.
13. Completed activities and old itinerary versions remain preserved.
14. Admin can maintain the essential destination, attraction, transport, graph and trekking data.
15. Core screens work at mobile, tablet, laptop and desktop widths.
16. The application does not offer booking, reservation or payment functionality.

---

# 22. Academic and defense positioning

Use this concise description consistently in the project report and defense:

**Smart Trip Planner is a responsive web-based system that generates personalized multi-day travel itineraries by ranking attractions according to user preferences, optimizing the visiting sequence, scheduling activities within available dates and hours, and estimating trip expenses. The system uses the Weighted Scoring Algorithm and TSP with the 2-opt heuristic as its two primary algorithms. Supporting procedures include Dijkstra's shortest path on a curated travel graph, constraint-based scheduling, cost estimation and dynamic replanning. It supports city travel and selected hiking/trekking itineraries, with manual trip-progress updates and no mandatory live GPS. The system is an itinerary planning and estimation platform, not a booking or payment service.**

## 22.1 Explain the algorithms in defense

**Weighted Scoring:** “This algorithm ranks attractions based on how well they match the traveler's selected interests, priorities, budget and other suitability factors. Each factor is normalized and multiplied by its assigned weight to calculate an overall score.”

**TSP with 2-opt:** “After selecting suitable attractions, the system creates an initial visiting order and applies the 2-opt heuristic to improve the route by replacing inefficient pairs of connections. The goal is to reduce the total supported travel cost, such as travel time or distance.”

**Dijkstra (secondary):** “The system also uses Dijkstra's algorithm on its own curated weighted graph to calculate a shortest supported path between graph nodes. It is a supporting graph algorithm, while the two primary algorithms remain Weighted Scoring and TSP with 2-opt.”

## 22.2 What the project does not claim

- It does not guarantee the globally optimal TSP route.
- It does not guarantee live road traffic.
- It does not provide complete nationwide trekking navigation.
- It does not continuously track the user's physical location.
- It does not guarantee that cost estimates match actual prices.
- It does not verify real-time attraction or accommodation availability.
- It does not book or pay for any travel service.
- It does not guarantee safety of a trekking route.

---

# 23. Final product definition

The final Smart Trip Planner is a responsive, web-based itinerary planning and optimization system for travelers planning city visits, intercity journeys, hiking and selected trekking trips in Nepal.

Its two primary algorithms are:

1. **Weighted Scoring Algorithm** for preference-based attraction ranking.
2. **TSP with 2-opt Heuristic** for improving the visiting order of selected attractions.

Its secondary supporting techniques include Dijkstra's shortest path on a curated graph, constraint-based day/time scheduling, Haversine proximity estimation, expense aggregation and dynamic replanning.

The system converts traveler preferences and trip constraints into a structured itinerary with ordered places, dates, times, supported route information and estimated expenses. It allows manual progress updates and regenerates the remaining plan when disruptions occur.

It is not a booking, reservation or payment platform. Its defining value is helping travelers decide **where to go, in what order, on which day and at what time, how to reach supported locations, and approximately how much the trip may cost**.

---

# Appendix A. Recommended seed data examples

Use sample records only after verifying their details.

Possible destination groups:
- Kathmandu Valley.
- Kathmandu.
- Lalitpur / Patan.
- Bhaktapur.
- Pokhara.
- Chitwan.
- Bandipur.
- Nagarkot.

Possible attraction categories:
- Heritage.
- Nature.
- Viewpoint.
- Museum.
- Religious site.
- Food/local experience.
- Adventure.
- Lake/waterfront.
- Village/settlement.
- Trailhead.
- Rest/overnight stop.

Possible transport modes:
- Bus.
- Taxi.
- Private vehicle.
- Ride-sharing estimate.
- Walking.

Possible trip pace defaults:
- Relaxed.
- Balanced.
- Packed.

Possible disruption types:
- Delay.
- Extra visit time.
- Attraction closure.
- Skip.
- Transport issue.
- User-reported weather concern.
- Other.

# Appendix B. Important implementation decisions to lock before coding

1. Choose one backend structure: Laravel MVC or plain PHP MVC-like structure.
2. Choose one CSS framework or a consistent custom CSS system.
3. Confirm the OSRM endpoint and supported profile for the development environment.
4. Confirm the initial curated destination and attraction dataset.
5. Confirm which road and trekking segments have verified data.
6. Confirm default scoring weights and how users can adjust importance.
7. Confirm whether the itinerary is an open route or return-to-start route for each trip type.
8. Confirm how multi-day route optimization is partitioned by day or region.
9. Confirm the currency and transport-rate assumptions.
10. Confirm the source and verification workflow for calendar occasions.
11. Confirm the retention rules for old itinerary versions and visit records.
12. Confirm the initial demo scenario for final defense.

Do not begin with every optional feature at once. Complete the core planning pipeline first: **input → attraction scoring → route optimization → day/time scheduling → cost estimation → itinerary display**. Then add calendar, progress and dynamic replanning on top of that stable pipeline.
