# Smart Itinerary Planner — Project Specification

## 1. Objective
Build an independent, intelligent travel planning application that generates feasible, personalized, budget-aware itineraries. Initially focus on Nepal, while keeping the data model extensible to other countries.

## 2. Development and reverse-engineering rules
- Create a new repository and implement the application independently.
- Reverse engineer existing applications only to understand observable workflows, feature requirements, interaction patterns and architectural concepts.
- Document observations separately from implementation decisions. Do not assume undocumented internals.
- Do not fork, clone into the new project, import source code, copy proprietary assets, or depend on an existing itinerary planner.
- Respect licenses, access controls, terms of service and intellectual property. Use only authorized research methods.
- Use original branding, UI components, database schema and business logic.
- Before implementation, produce a requirements matrix, architecture plan, ER diagram and phased backlog.

## 3. Technology stack
| Layer | Technology |
|---|---|
| Backend | Laravel, PHP (supported stable versions) |
| Frontend | Laravel Blade, Tailwind CSS, Alpine.js or vanilla JavaScript |
| Database | MySQL 8.4 LTS or compatible supported MySQL version |
| Authentication | Laravel session authentication; Sanctum for external API clients if needed |
| Maps | OpenStreetMap data, Leaflet.js, compliant tile provider |
| Routing | OSRM-compatible routing service using OpenStreetMap data |
| Geocoding | Nominatim-compatible service; respect usage limits |
| Weather | Open-Meteo |
| AI | Provider-neutral LLM adapter, optional Gemini or OpenAI |
| Background jobs | Laravel Queue, Redis |
| Testing | Pest or PHPUnit, Playwright |
| Deployment | Docker Compose, Nginx |

Render pages with Blade templates, layouts and components. Use JavaScript only for interactive maps, drag-and-drop and asynchronous updates. Do not introduce Vue, Inertia, PostgreSQL or PostGIS. Display OpenStreetMap attribution and use a tile/geocoding provider appropriate to expected traffic.

Pin compatible dependency versions. Keep API credentials in environment variables. Verify provider terms, quotas, attribution and production usage requirements.

## 4. Roles
- Guest: browse destinations and explore sample plans.
- Traveler: manage preferences, generate and edit trips, track expenses and export itineraries.
- Administrator: manage destinations, attractions, categories, costs, data quality and users.

## 5. Functional requirements
### 5.1 Trip creation
Collect destination(s), dates, party size, total budget, currency, interests, accommodation preferences, transport mode, daily available hours, accessibility needs, travel pace, starting location and mandatory attractions.

### 5.2 Destination discovery
Provide searchable attractions with categories, coordinates, estimated visit duration, entry fees, opening hours, ratings where licensed, accessibility and source freshness. Support filters and saved places.

### 5.3 Smart itinerary generation
Generate day-wise activities with start/end times, travel time, transport mode, estimated cost and reasons for selection. Respect opening hours, mandatory visits, daily time limits, budget and travel feasibility. Return alternatives or explain infeasibility instead of inventing availability.

### 5.4 Interactive planner
Provide a map and timeline, drag-and-drop activities, add/remove places, lock activities, regenerate a day, undo edits and recalculate costs and routes. Validate all changes server-side.

### 5.5 Budget management
Track estimated and actual expenses for accommodation, meals, transport, activities and contingency. Distinguish per-person and group costs. Default to NPR for Nepal. Never silently exceed the budget.

### 5.6 Dynamic replanning
Replan unlocked activities when weather, costs, opening hours or user preferences change. Preserve completed and locked activities. Show changes and obtain confirmation before replacing a saved plan. Do not imply live road closure data unless a verified source exists.

### 5.7 AI travel assistant
Translate natural-language preferences into structured inputs, explain recommendations and suggest alternatives. Validate AI output against the database and optimization engine. Do not let an LLM fabricate prices, schedules or travel times.

### 5.8 Additional modules
Trip sharing with explicit permissions, PDF export, favorites, expense reports, admin dashboard and audit logs. Booking and payments are outside the initial scope.

## 6. Algorithms and optimization
### 6.1 Content-based recommendation
Represent user interests and attraction categories as weighted vectors. Calculate cosine similarity and combine with normalized quality and preference scores. Handle zero vectors and missing data. Keep mandatory attractions separate from optional recommendations.

### 6.2 Budget selection
Use 0/1 Knapsack as a baseline to maximize attraction utility under the remaining activity budget after fixed expenses. Use integer minor units or bounded discretization. Include transport costs during final validation; knapsack alone does not guarantee route feasibility.

### 6.3 Geographic grouping
Use geographic clustering or distance-matrix-based grouping to propose daily activity groups. Rebalance clusters for opening hours and time capacity. Do not treat straight-line distance as actual road travel time.

### 6.4 Route optimization
Use a routing service to obtain a travel-time matrix. Apply Nearest Neighbor followed by 2-opt as a baseline. Preserve fixed endpoints and locked activities. Evaluate time windows and directed travel times after every candidate change.

### 6.5 Scheduling and joint optimization
Model the overall problem as a multi-day orienteering problem with time windows and budget constraints. Start with a PHP heuristic using feasible insertion, local search and repair. Optionally introduce a separate OR-Tools service for larger instances later.

Maximize total preference utility minus weighted travel time and cost, subject to:
- Total estimated expense <= budget.
- Activities fit opening hours and daily available time.
- Travel time, visit duration, meals and breaks are included.
- Mandatory and locked activities are preserved.
- No overlapping activities or unintended duplicate visits.
- Unreachable routes are excluded or explicitly flagged.

Return a feasible solution, not a claim of global optimality. If infeasible, explain which constraints conflict and propose changes.

### 6.6 Pipeline
```mermaid
flowchart TD
 A[Validate trip preferences] --> B[Retrieve candidate attractions]
 B --> C[Score recommendations]
 C --> D[Estimate fixed costs and travel matrix]
 D --> E[Select and group activities]
 E --> F[Optimize routes and schedule]
 F --> G{Feasible?}
 G -->|Yes| H[Save itinerary version]
 G -->|No| I[Repair or explain constraints]
 I --> F
 H --> J[Map, timeline and budget summary]
```
Bound repair iterations and return an infeasibility result when the limit is reached.

## 7. Architecture
Use a modular Laravel monolith initially. Controllers handle requests, Form Requests validate input, policies authorize access, services orchestrate use cases, algorithm classes perform deterministic computations, and provider adapters isolate external APIs. Use queues for expensive generation and caching for routing matrices. Persist itinerary versions transactionally.

```text
app/
  Algorithms/
    PreferenceScorer.php
    Knapsack.php
    GeographicClusterer.php
    NearestNeighbor.php
    TwoOpt.php
    ScheduleOptimizer.php
  Services/
    ItineraryService.php
    RecommendationService.php
    BudgetService.php
    ReplanningService.php
  Integrations/
    Routing/
    Weather/
    AI/
  Models/
  Policies/
  Jobs/
  Http/Controllers/
  Http/Requests/
resources/js/
  Pages/
  Components/
  Composables/
  Types/
database/migrations/
database/seeders/
tests/
```

## 8. Database design
| Table | Key fields |
|---|---|
| users | id, name, email, password |
| destinations | id, name, country_code, timezone, coordinates |
| categories | id, name |
| attractions | id, destination_id, name, coordinates, visit_minutes, entry_fee_minor, currency, source, verified_at |
| attraction_category | attraction_id, category_id |
| opening_hours | attraction_id, weekday, opens_at, closes_at |
| opening_exceptions | attraction_id, date, closure or special hours |
| user_preferences | user_id, category_id, weight |
| trips | id, user_id, dates, budget_minor, currency, party_size, constraints |
| trip_destinations | trip_id, destination_id, sequence |
| itineraries | id, trip_id, version, status, estimated_cost_minor |
| itinerary_days | id, itinerary_id, date, start_location, end_location |
| itinerary_items | id, day_id, attraction_id nullable, type, start_at, end_at, cost_minor, locked, sequence |
| route_legs | id, day_id, origin, destination, travel_seconds, distance_meters, mode |
| expenses | id, trip_id, category, amount_minor, currency, incurred_at |
| trip_members | trip_id, user_id, permission |
| generation_runs | id, trip_id, status, algorithm_version, diagnostics |

Use MySQL foreign keys, unique constraints, appropriate cascade rules and UTC timestamps with explicit trip time zones. Store latitude and longitude as decimal columns; optionally use MySQL POINT with SRID 4326 and spatial indexes. Use ST_Distance_Sphere for straight-line proximity, not road travel time. Store monetary values in integer minor units and document currency conversion assumptions.

## 9. API contract
All private endpoints require authentication and trip-level authorization. Use versioned JSON endpoints where needed alongside Blade web routes.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /api/v1/destinations | Search destinations |
| GET | /api/v1/attractions | Filter attractions |
| POST | /api/v1/trips | Create trip |
| GET/PATCH/DELETE | /api/v1/trips/{trip} | Manage trip |
| POST | /api/v1/trips/{trip}/generate | Queue generation; return 202 and run ID |
| GET | /api/v1/generation-runs/{run} | Check status and diagnostics |
| GET | /api/v1/trips/{trip}/itineraries | Retrieve versions |
| PATCH | /api/v1/itinerary-items/{item} | Edit or lock activity |
| POST | /api/v1/trips/{trip}/replan | Generate proposed revision |
| POST | /api/v1/itineraries/{itinerary}/activate | Accept revision |
| GET/POST | /api/v1/trips/{trip}/expenses | List or add expenses |
| GET | /api/v1/itineraries/{itinerary}/export | Export PDF |

Use consistent validation errors, pagination, rate limits and idempotency for generation requests.

## 10. User interface
Create original responsive pages: landing page, login/register, traveler dashboard, destination explorer, trip setup wizard, itinerary workspace (map + daily timeline + budget), AI assistant, expense tracker, shared trip view, settings and admin dashboard. Include loading, empty, error and infeasible-plan states. Ensure keyboard navigation and accessible labels.

## 11. Security and reliability
Use Laravel policies to prevent IDOR, CSRF protection for session requests, server-side validation, output escaping, secure password hashing and rate limiting. Restrict outbound provider requests to approved hosts. Never expose secrets or send unnecessary personal data to AI providers. Treat external and AI content as untrusted. Add provider timeouts, bounded retries, cache expiration and graceful fallback. Label stale or estimated data. Do not present trekking or weather advice as a safety guarantee.

## 12. Testing and evaluation
- Unit-test scoring, budget selection, route improvement and scheduling.
- Test zero budget, impossible mandatory visits, closed attractions, missing routes, overnight hours, duplicate visits, locked activities and provider failures.
- Test authentication, cross-user access denial, input validation and version consistency.
- Run end-to-end tests for trip creation, generation, editing and export.
- Compare manual or naive baseline plans with optimized plans using total travel time, cost, preference utility, constraint violations and runtime.
- Use reproducible seeded datasets and report actual measurements; do not invent performance results.

## 13. Implementation roadmap
| Phase | Deliverable |
|---|---|
| 1 | Independent research, requirements, wireframes, ERD, DFD and architecture |
| 2 | New Laravel/Blade repository, authentication, database and CI |
| 3 | Destination catalog, admin management and trip CRUD |
| 4 | Recommendation engine, budget selection and routing adapter |
| 5 | Scheduling engine, generation jobs and feasibility validation |
| 6 | Interactive map, timeline, editing and itinerary versioning |
| 7 | Weather-aware replanning, optional AI assistant, expenses and export |
| 8 | Security review, testing, evaluation, documentation and deployment |

## 14. Acceptance criteria
A traveler can create a trip, generate a personalized itinerary, inspect the route and cost, edit activities and regenerate unlocked portions. Every successful plan passes budget and scheduling validation. Infeasible requests return actionable explanations. The application works without an LLM for core optimization. All private resources are access-controlled. The repository contains original implementation, setup instructions, tests, seed data provenance and algorithm documentation.

## 15. Instructions for the coding agent
Act as a senior Laravel/Blade architect and optimization engineer. Treat this document as the product specification. Start by inspecting the current workspace and identifying whether it is empty or already contains independently created code. Produce an implementation plan and ask for approval before scaffolding or making major architectural changes. Do not introduce an existing itinerary planner repository or copy its implementation. Build incrementally, run tests after each phase, document assumptions and report blockers. Do not claim a feature is complete until its acceptance tests pass. Prefer simple maintainable code over unnecessary microservices.
