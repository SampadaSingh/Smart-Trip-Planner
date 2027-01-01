# Development progress and next steps

Last updated: **2027-01-02 (Asia/Kathmandu)**.

## 2027-01-02: Times shown in hours and minutes

- Durations read "45 min", "2 hr" or "6 hr 15 min" instead of only minutes, on traveler pages, the PDF, maps, treks and admin details. From one hour up they are rounded to 5 minutes.
- Exact minutes are kept in the before/after comparison of a better order, reported delays and admin details. Saved data and planning still use minutes.
- Code: `app/Support/Duration.php` and `resources/js/duration.js` (same rules); tests: `DurationTest`, `duration.test.js`. Notes saved inside older itineraries keep their old wording.

## 2027-01-01: Place photos load again

- Place photos used Wikimedia's redirect links, which became very slow or returned errors. Pages now use the image server's direct address, built from the stored link (`app/Support/CommonsPhoto.php`). The stored links did not change.
- A refused photo is asked for again up to three times; until it loads, the plain placeholder shows instead of a broken icon (`resources/js/photos.js`).
- Photos still come from Wikimedia, so they need an internet connection. No copies are stored in the project.

## 2027-01-01: New logo and lighter design on the traveler pages

- New "Route to marker" logo (header, footer, browser tab icon). White cards on a light page; green only for the main button, logo, current menu item and map.
- Shared look: `resources/css/theme.css`, loaded last and limited to `body.ui`. Older page styles sit in the `pages` layer below it.
- Dashboard: today's or the next trip first, **Coming up**, and **Worth checking** (clashing trip dates, unsettled shared expenses). Code: `app/Services/TravelerDashboard.php`.
- Explore: one place per row, all filters in one panel. My Trips: four equal cards per row.
- Trip and itinerary: key numbers in one strip, sections as tabs, one-line stops that open on click. On the trip page, places kept as a preference only are listed last.
- Create trip: description and a different ending location are under **More options**. Festivals: month buttons. Saved places: packages and places side by side.
- Phones and tablets: fixed bottom menu (Home, Explore, Trips, Expenses, More); map first on trip pages with the main action fixed at the bottom. The itinerary's Plan/Map switch is gone.
- Landing, login and register got the logo and colours only, not a new layout. The admin area keeps its own sidebar, compass icon and green; only its browser tab icon and a few shades changed.
- Tests: `TravelerDashboardTest`, `tests/JavaScript/sections.test.js`; two tests that checked the removed Plan/Map switch were updated. No migration.

## 2026-12-31: Scoring weights documented as implemented

- `design.md` §7.2 and the algorithm documents now give both weight profiles the code uses: itinerary planning (interest 50%) and trip recommendations (interest 30%). No code or weight changed.

## 2026-12-30: Replanning from the place you are at

- Today's visits have **Staying longer here?** with +15, +30, +60 minutes and **Leaving now**: one step to a revised plan for the rest of the day, using the current time.
- The place you are at is kept even if Start was not pressed (before, it could be scheduled a second time), and its saved end time is when you leave.
- Fixed: replanning a long trip (about 60 visits or more) returned a server error because one travel-time request asked for too many locations.

## 2026-12-30: Dynamic replanning

- The active itinerary has **Something changed? Replan the rest of the trip**: delay, longer visit, closed or skipped place, weather, transport or other, with the day, time, minutes lost, reported location and a note.
- Visits started or done are kept. The rest are ranked with Weighted Scoring, placed from the reported time and place, ordered with TSP 2-opt on that day and scheduled again; what does not fit moves to a later day or is named with the reason.
- The result is a proposal with a before/after list. Nothing changes until it is activated. Reports are listed under **Disruption history**.
- Code: `app/Services/Planning/ItineraryReplanning.php`; tests: `ItineraryReplanningTest`. No migration (uses `trip_disruptions`).
- Not done: demo/simulation mode, trek replanning.
- `design.md` no longer includes Dijkstra or the road graph.

## 2026-12-29: Best months to visit on the place page

- The full details page shows one line such as "Best months to visit: Oct–May", from 2021–2025 Open-Meteo history at the place's location, and warns when the chosen visit month (today by default) is not suitable.
- Explore's place panel shows the same: the best-months line and a "Not suitable in <month>" label for the visit month.
- The advice depends on the kind of place: temples, museums and heritage sites are "any time of year"; waterfalls Jun–Oct; lakes, caves, viewpoints and parks follow the local weather. The advice is a green label; a warning is added only when the visit month is unsuitable.
- It is typical weather only: it does not change itineraries. The 7-day forecast panel is unchanged.

## 2026-12-29: Festival and holiday calendar

- Trip and itinerary pages warn when the dates include a festival or holiday at one of the trip's destinations, marked "Closures likely" or "Crowds likely". A Festivals page lists upcoming dates by month.
- Data: `database/data/festivals.php`, Dec 2026 to Dec 2027. These are expected dates from travel calendars (the 2027 government notice was not out). Update it each year.
- Warnings only: the planner does not move visits or change opening hours for festivals.

## 2026-12-29: Expense invitations inside the invited account

- No invitation links. Adding a tripmate by email shows the invitation in that person's account (Dashboard, Profile and Expenses, with a count beside "Expenses"), with Accept and Decline.
- If the email has no account yet, the invitation appears once they register with it. The name is optional, and earlier tripmates are suggested while typing the email.
- Open limitation: registration does not verify email addresses, so whoever registers an invited address first sees that invitation. Turn on email verification before real users share expenses.
- No database migration. Invitation links sent earlier no longer work; those invitations show in the account instead.

## 2026-12-29: Opening hours only where there is a source

- No hours are guessed. Demo schedules and "open at any time" based on the type of place were removed; 14 attractions have sourced hours and the other 100 are "unknown" (itineraries assume 09:00–17:00 with a warning).
- Venue's own page: Garden of Dreams, Narayanhiti Palace (09:30–14:30, closed Tuesday and Wednesday), Gupteshwor Cave. Shown with "check before you go": Tansen Durbar, Davis Falls, Natural History Museum, Patan Museum, Bat Cave, Shashwat Dham.
- Still unknown because sources conflict or are missing: Hanuman Dhoka and Mahendra Museum, Pujarimath, Nepal Olympic, Panauti and Old Gurung museums. Boudhanath, Swayambhunath, Basantapur (Kathmandu) Durbar Square, Phewa and Begnas are shown as open 24 hours (check before you go): restored on request from `NepalVerifiedCatalogSeeder`, whose cited pages did not load.
- Fewer attractions are fully planning-ready and match the "open now / open on" filters.
- Data: `database/data/attraction_hours.php`; apply elsewhere with `php artisan catalog:set-opening-hours`. Previous values: `storage/app/backups/opening-hours-before-2026-12-29.json`.

## 2026-12-29: Fuller descriptions for catalog attractions

- All 114 attractions have a written visitor description of two or three sentences (what it is, what is there, why it matters), in `database/data/attraction_descriptions.php`. Facts were drawn from Wikipedia introductions where one exists and general knowledge otherwise; places with little public information have shorter, general text and should be checked by someone who knows them. Map-only places are unchanged.
- Another machine gets the same text with `php artisan catalog:describe-attractions --replace`.
- Previous values: `storage/app/backups/attraction-descriptions-before-2026-12-29.json`.

## 2026-12-29: Descriptions show only information about the place

- The generated introduction is now short and neutral, for example "Lake in Pokhara. Allow about 90 minutes for a visit." It no longer mentions check dates, fee confirmation, review status or the "demo assumption" notes, and the map panel no longer adds ", verified" to the source line.
- `App\Support\VisitorText` removes record notes from descriptions, visitor notes and accessibility text when they are read, so later imports are covered too. Stored text is unchanged and the planning checks still use it. 33 map descriptions were affected (phone numbers, "start", "class A", editor remarks).
- The Garden of Dreams text was edited in the database; its old values are in `storage/app/backups/descriptions-2026-12-29.json`.

## 2026-12-29: Places reviewed, unreadable names fixed

- On the owner's request, the 37 attractions awaiting review are marked verified in one pass (all 114 are now). Only name and location were checked; opening hours, fees and visit length for these are still unknown, so itineraries keep showing them as estimates. "Maru, Kathmandu" became "Maru", and one temple description was corrected.
- Map places: 36 were renamed (mostly height-only peaks and passes, e.g. "Peak 6142 m") and 26 meaningless names ("#", "..", "R", bare numbers) became unnamed. A later OSM sync can bring the old names back.
- Places without a name ("OSM node 123") stay on the map, labelled by type ("Unnamed water"), but are not listed in search results. Nothing was deleted.
- The 33 height-only peaks and passes were checked against OpenStreetMap and Wikidata by position and height, and the most prominent by web search. Two are second copies of named peaks and were merged into them (3637 m is Muldai, 5405 m is Himnadi Chuli). No name could be confirmed for the other 31, so they keep the height label.
- Old values: `storage/app/backups/places-review-2026-12-29-145057.json`.

## 2026-12-28: Simpler generation popup

- The "Creating your itinerary" popup shows the spinner, heading, **Cancel** and **Hide** only; the step list and hint line are gone. Messages still appear for slow, stalled or failed planning.
- Checks: JavaScript tests, related PHP tests (192) and `npm run build`; the popup was not viewed in the browser.

## 2026-12-28: Weather suitability

- Place pages show the next 7 days rated **Suitable**, **Fair** or **Not suitable**; itinerary days within 16 days show the same, with up to three museums suggested when rain, heat or cold makes it less than Suitable.
- Each rating has a sky icon (sun, cloud, rain, storm, snow or fog) in `components/weather-badge.blade.php`.
- `app/Services/Weather/WeatherSuitability.php` reads Open-Meteo (free for non-commercial use, no key), cached 3 hours. A failed or missing forecast shows nothing, and saved plans are never changed. Turn off with `WEATHER_ENABLED=false`.
- The rating rules are our own thresholds, not an official standard. The forecast uses the day's first mapped stop.
- Not done: weather on the Explore map panel, trip overview and printed PDF; replanning around bad weather.
- Checks: full PHP suite (724), `npm run build`; viewed a place page and a trek itinerary day. The indoor suggestions and mobile widths were not viewed.

## 2026-12-28: Neutral white backgrounds

- Replaced the blue-gray page background and borders with warm white `#FAFAF8`, secondary `#F7F8F5` and border `#E5E8E3`; the pale blue `ice` colour is now neutral. Green brand colour and layout unchanged.
- Changed `app.css`, `workspace.css`, `expenses.css`, `planner.css` and the `app` layout. Status badges keep their blue.
- Checks: `npm run build`; viewed My Trips, dashboard, trip detail, expenses, Explore and login. Itinerary, forms, profile and mobile widths not viewed.

## 2026-12-28: More Sumo / jeep fares

- Added listed seat fares (Kathmandu to Pokhara 850, Gorkha 640, Birgunj 1,000, Janakpur 1,150, Dharan 1,900, Jiri 1,200; Hetauda to Bharatpur 350). Sources are booking and travel pages found by web search; none is official and no Balkhu operator price list was found.
- Admin transport pricing: route fares are headed **Per person**, and a rule's minimum fare shows under its base.
- Live database updated with `RoadTransportModeSeeder`. Checks: seeder, DoTM and admin tests (83), `npm run build`; admin page not checked in the browser.

## 2026-12-28: Sumo / jeep option and more fares

- New transport mode **Sumo / jeep (shared)**: NPR 8 per estimated km, minimum 100, with listed fares Kathmandu-Hetauda 600 and Salleri 3,500.
- Researched bus fares for routes DoTM does not list: Hetauda 400, Bharatpur 600 (tourist 1,000). Stored in `transport_route_fares` as `researched`, pending.
- Kathmandu, Lalitpur and Bhaktapur now count as one city for bus fares (25 to about 40). Taxi minimum 300 (assumption).
- Live database updated with `RoadTransportModeSeeder`. Still estimates: unlisted routes use a per-km rate, and towns outside the valley and Pokhara have no local bus rate.
- Removed a test assertion for the profile hint text removed earlier. Checks: full PHP test suite and `npm run build`; not checked in the browser.

## 2026-12-28: Bus estimates use the DoTM fare list

- Trip estimates now use the DoTM route fare (ordinary bus) between the two towns, both directions, shortest listed road. Unchecked rows stay "pending" and are shown as "DoTM listed" estimates. Before, they were never used.
- Routes not listed: NPR 4.50 per estimated km (was 3), minimum 25. Short, hilly routes such as Kathmandu-Hetauda still come out low (about 250; Sumo seats are reported at 500-750).
- Local bus, minimum NPR 25 in Kathmandu, Lalitpur, Bhaktapur and Pokhara. Student fare (NPR 20) is not modelled. Replaced a Kathmandu rate edited in admin (20 + 1/km, minimum 20).
- Live database updated; saved itineraries keep their old figures until regenerated.
- Prices compared with news, booking and travel pages from web search; tourist/deluxe tickets cost about 1.2-1.5 times the DoTM ordinary fare or more.
- Checks: transport, itinerary and planning tests passed.

## 2026-12-28: Explore photos and easier filtering

- Explore showed no photos because place data only read reviewed media and local files. It now also uses the catalog's Wikimedia photo, in the result list and the place details.
- Filters: Where, category chips (all of them, plus All), Free entry / Open now / Family-friendly toggles, Clear filters, and the rest under **More filters**. Choices apply as soon as they change.
- Result cards have a thumbnail and open on a click anywhere. The "Saved choices" tab on Explore is now **My route**.
- Renamed the "Demo Administrator" account to "Administrator" (live database and the seed default).
- Checks: related PHP tests (283) and JavaScript tests passed, `npm run build` passed, checked in the browser as a visitor.

## 2026-12-28: "Free" for zero entry fees on Explore

- Place details on the Explore map printed a zero fee as "0 NPR per person"; it now says **Free**. The place page already did.
- Checks: JavaScript tests and `npm run build` passed. Not checked in the browser.

## 2026-12-28: Saved places shown as photo cards

- Saved Places listed only name, city and category. Each place is now a card with photo, short description, visit time, entry fee for the traveller's nationality and a link to the place page.
- Fixed a Blade error found while doing it (an inline `@php(...)` above a `@php` block).
- Checks: geographic, package recommendation and admin workspace tests (52) passed, `npm run build` passed, page checked in the browser with the two saved places.

## 2026-12-28: Recommendation photos and clearer place saving

- Recommended trips now show photos. The cards only read `place_media`, which is empty; they now fall back to the linked package photo (treks) and the attraction's catalog photo.
- On Explore, the button is **Save place** when no trip is selected (it was "Select place"). A card for an already planned trip is marked **In your trips** instead of "Saved", which read as a saved place.
- Saving itself worked; nothing had been saved. Nyatapola Temple and Swayambhunath were saved for the demo traveller to test it.
- Checks: related PHP tests (118) and JavaScript tests passed, `npm run build` passed. Not checked in the browser.

## 2026-12-28: Simpler profile page

- The profile is one narrow page with three sections (About you, How you like to travel, What you enjoy) and one Save button, instead of three tabs across the full width.
- Current password appears only when the email address is changed. Fields, validation and saving are unchanged.
- Checks: profile and preference tests and JavaScript tests passed, `npm run build` passed; checked in the browser at desktop and 375px from sample data.

## 2026-12-28: Expenses redesigned as a shared ledger

- `/app/expenses` shows active trips, total shared expenses and outstanding money, then one table row per trip (tripmates, spent, outstanding, your own balance, status).
- A trip's expenses page has a summary strip, a ledger table with expandable splits, and a Balances panel with net balances, suggested settlements, Record payment and recorded reimbursements. Adding and editing use a dialog with a live split preview. Tripmates and Budget & estimates (collapsed) sit under the ledger, beside Balances.
- **Export PDF** opens a print-friendly report that the browser saves as a PDF, like the itinerary export; no PDF library. It needs the same access as the expenses page and leaves out email addresses and invitation links.
- Splitting, balances, reimbursements, validation, permissions and the database are unchanged. Added: the export route and the figures for the overview.
- Checks: expense tests passed, JavaScript tests passed, Pint, Blade compilation and `npm run build` passed. Both pages checked in the browser at desktop and 375px from a throwaway SQLite fixture. Saving the report to an actual PDF file was not tried.

## 2026-12-28: Travel interests are simple tags

- Profile and trip editing show selectable tags instead of 0 to 1 weight boxes. Selected interests are saved with weight 1.0.
- Older weights need no migration: any positive weight counts as selected, and new trips and recommendations treat selections equally. Existing trips keep their weights until their form is saved.

## 2026-12-28: Saved packages listed with saved places

- Saved Places now lists saved packages too, newest first, with a remove button. Before, they appeared only behind the "Saved packages" link on Treks & packages.

## 2026-12-28: Cleaner treks & packages cards

- Package cards no longer show the match reason, the source and updated line, or the photo credit. Ranking is unchanged.
- The source and photo credit still appear on the package page.

## 2026-12-24: Compact itinerary page with day route lines

- Title, trip facts (including distance) and actions share one header card; notices are one thin line each; the day rail, agenda and map fill the screen. Stop cards are shorter.
- The map joins the selected day's stops in visit order. Saved road geometry and road previews are used when available; otherwise a dotted straight line in the day colour is drawn and labelled "not a road". Explore places are never joined.
- On small screens the site header scrolls away so the Plan/Map switch and the days stay in reach.
- Presentation only: no planning, pricing, routing or database changes. Checked at 320 to 1920 px from rendered test data.

## 2026-12-24: Shortest order is kept, and edits keep what the traveller set

- **Cause of the wrong routes:** after 2-opt, `SegmentSchedule::improve` accepted the packages' usual order even when it took up to 10% longer (since d25df69), and 2-opt itself stopped after 2 passes and 12 moves. The usual order now only breaks ties and 2-opt uses its documented limits. Engine `complete-journey-v6`.
- **Optimize this day** also uses 2-opt, leaves started and finished visits in place, and shows the figures before and after or says that no shorter order was found.
- **Edits:** plans with a day without visits, or a travel day that starts early, can be edited again. Saving no longer clears fixed times. A removed visit takes its fixed time and length with it. Reasons for left-out places survive an edit. The page returns to the edited day.
- A place removed by hand stays out when the trip is generated again.
- **Labels:** by road, on mapped paths and estimated are told apart, also in mixed totals. A journey is shown before the waiting that follows it. Fixed times are under a collapsed **Set time**.
- **Optimize route** for Saved choices may now change the first and last stop as well. Before, both were fixed, so three stops could never be reordered.
- The Explore route preview never returns a longer order than the one asked for, and no longer fails when that order has no complete route.
- Checks: PHP 721 passed, JavaScript 68 passed, Pint, Blade compilation and `npm run build` passed. Page checked in the browser from rendered test data. No migrations. Not tested: live routing services and the live queue worker.
- Itineraries saved earlier keep their old order until they are generated or optimized again. Restart the planner worker so that it loads the new engine.

## 2026-12-24: The three failing tests are fixed

- Route preview, matrix and optimization now answer 422, not 500, when a travel mode's routing profile is switched off (`RoutingRequest`).
- The Nepali entrance fee migration checks for the fee note columns before reading them, so it runs on a partly upgraded database. Databases that already ran it are unaffected.
- The MySQL account upgrade test compares the columns that existed before the upgrade, so a new column no longer fails it.
- Checks: PHP 700 passed, MySQL integration 23 passed, Pint passed on the changed files.

## 2026-12-24: Phase 07 end-to-end verification (no code changes)

- Browser run on a throwaway SQLite fixture with a fake map service: create, generate, activate, Explore sync (3 added, 1 removed), Back and refresh, date and destination change, failed generation and retry, trip changed while a job waited, popup and pages at desktop and 375px widths, another account's trip refused.
- PHP: 699 passed, 1 failed (PlanningReferenceManagementTest transport profiles, already failing). JavaScript: 63 passed. `npm run build` passed.
- MySQL integration (`-c phpunit.mysql.xml`): 21 passed, 2 failed, both from earlier work: `MySqlAccountPreferencesTest` compares whole user rows and now sees the later `nationality` column; `MySqlReviewedPlanningCatalogTest` fails because `2026_12_23_000002_add_nepali_entrance_fee_to_attractions` reads `fee_source_notes` before checking it exists.
- Read-only checks on local MySQL found no orphan, duplicate, ownership or revision problems. All 12 trips and 15 generation runs in the 2026-12-23 backups are still present; trips 11 and 12 are soft deleted.
- Limitations seen: a place removed from Saved choices can come back as a suggestion when the whole itinerary is regenerated; an old version's page says "outdated" even when a newer active one exists; one proposal per generation.
- Not tested: the live map and routing services, and the live queue worker.

## 2026-12-24: Documentation matches the trip and itinerary workflow

- [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md) now covers trip creation through activation, Saved choices, sync, revision rules and the popup.
- Tables and statuses are in [DATABASE_DESIGN.md](DATABASE_DESIGN.md); address and typography conventions in [UI_IMPLEMENTATION.md](UI_IMPLEMENTATION.md).
- `design.md`, the README and the architecture document mark what is implemented and what is not. Documentation only.

## 2026-12-24: Shorter addresses, clearer text, no repeated map disclaimer

- The OpenStreetMap "not verified" message is no longer shown, on old or new plans. Stops it applied to carry a small **Map suggestion** tag. The stored notes are unchanged, and so is the OpenStreetMap map attribution.
- Start and end locations show as "Kalanki, Kathmandu" on the trip page, itinerary, map, budget lines, calendar and PDF (`app/Support/ShortAddress.php`). MySQL keeps the full address and coordinates; the edit form still shows the full value so saving cannot shorten it.
- Headings are darker and descriptions lighter across trip, itinerary, Explore, place and budget pages (`resources/css/typography.css`).
- Checks: PHP 699 passed, 1 failed (the transport-profile test that was already failing); `npm run build` passed; desktop and mobile checked in an isolated SQLite browser fixture. No migrations.

## 2026-12-24: Generation shows in a popup, not a waiting page

- **Generate** stays on the current page and opens a popup (`resources/js/generation-modal.js`) with four steps driven by the job's real stage. It follows the same queued job and status address.
- Success opens the new proposal, ready to activate. If the popup was hidden, the button reads **View your itinerary** instead.
- Failure shows a plain message with **Retry**. Repeated clicks send one request; a lost connection, a stalled planner and a 10-minute wait each end in a message.
- A trip opened while planning is running reopens the popup. A pending run's address now redirects to the trip.
- One proposal is produced per generation, as before. Without JavaScript the form still posts, and the trip page says to reload.
- Removed `itinerary-status.js` and the waiting section of the itinerary page.
- Verification: 685 PHP tests pass (the PlanningReferenceManagementTest transport one still fails), 63 JavaScript tests and the build pass. Checked in the browser on a throwaway SQLite fixture: three quick clicks, failure, retry, success, activate, phone width.

## 2026-12-24: Saved choices join the active itinerary

- Opening the active itinerary now adds newly saved choices and takes out withdrawn ones, with no Generate step (`App\Services\Planning\ItinerarySync`). The result is a new active version (`version_reason` = `replan`); the earlier one is kept.
- New places try their chosen day first, then the position adding the least straight-line distance. Existing visits keep their day and order; locked times, visit lengths and progress are kept. Free time and map suggestions may be dropped to make room.
- A place that does not fit stays in Saved choices and is listed on the itinerary with the reason. A visit removed in the editor is not put back (recorded from this change on).
- Applies only when nothing but choices changed. Other setting changes still need "Generate updated itinerary"; trek plans are not synced.
- Explore keeps its "Open itinerary" link after a save, and drops the stale "Add to date" buttons.
- No migration. `algorithm_summary_json` gains `unplaced` and `removed_by_you`.
- Verification: 684 PHP tests pass (the PlanningReferenceManagementTest transport one still fails), 59 JavaScript tests, the MySQL generation tests and the build pass. Checked in the browser on a throwaway SQLite fixture: save in Explore, open the itinerary, remove, reopen.

## 2026-12-24: Saved itineraries stay reachable; only planning changes outdate them

- Why they seemed to disappear: the trip page linked only to the active itinerary, so an unactivated proposal was easy to lose. It now shows **Review proposal**, the active itinerary and every saved version.
- `App\Services\Planning\TripItineraries` reports a trip as not generated, generating, proposed, selected, outdated or failed. Outdated means built for an older input revision; versions are never restamped. No new tables or columns.
- Renaming, editing the description, archiving, restoring and completing no longer raise the revision. A hidden `details_token` on the edit form still stops an old tab from undoing a rename.
- A job that finishes after a newer result is discarded, and saving an itinerary edit cancels a generation still waiting.
- Back and forward reload trip and itinerary pages; unsaved itinerary edits warn before leaving.
- No Generate button while a proposal or active itinerary matches the trip.
- Verification: 675 PHP tests pass and the earlier PlanningReferenceManagementTest transport one still fails; 57 JavaScript tests, 3 MySQL tests and the build pass. Checked in the browser on a throwaway SQLite fixture: generate, back, forward, activate, rename, traveller count change.
- Versions already outdated by an earlier rename stay outdated; generate again.

## 2026-12-24: Select place from the map panel

- "Select place" beside "Full details" adds the place to the selected trip, or to Saved places without a trip.
- A selected map place becomes an attraction marked `needs_review` with `data_source = traveller_selection`; admins review it under Places. Food and lodging cannot be selected.

## 2026-12-24: One place panel on Explore

- The marker popup and the place panel opened together. Explore now uses only the panel; "Full details" expands it in place and it becomes a bottom sheet on phones.
- Removed the separate map-place page (`/source-places/{id}`, `geographic/source.blade.php`).

## 2026-12-24: Descriptions for map places

- Map places show a short description built from the imported record (type, distance and direction from the destination, elevation, fee and cuisine where tagged) and opening hours where the record has them. Nothing is written to the database.
- Removed "cannot be saved" and "pin may not mark the entrance" lines from the place panel.

## 2026-12-24: Nearby places in Explore

- A destination with no listed attractions now shows named map places within about 10 km, nearest first. "More places on the map" also has the Destination filter. These places are browse-only.

## 2026-12-24: Less text on the trip page

- Removed the long explanations under Itinerary, Places to visit and the map; each keeps at most one short line.
- Trip settings are shown as labelled boxes, interests as chips (without weights), and per-day hours in one "Day by day" box.

## 2026-12-23: Complete itineraries and a reliable queue

- Why requests stayed "queued": nothing was running a worker for the `itineraries` queue, and nothing noticed. Why others failed: a destination without reviewed places (most of the 3,661) was refused, although only about 100 places in 16 destinations are reviewed.
- Engine `complete-journey-v5` plans the whole journey: meals and changes on the way (Bandipur through Dumre), time at the destination, nights and the return. Without reviewed places it uses free time and labelled OpenStreetMap suggestions. Missing or absurd road routes become labelled estimates.
- Queue: runs are queued, processing, completed, failed or cancelled, with heartbeat, stage and reason. Lost jobs and stopped workers are recovered, attempts are limited, and waiting requests fail visibly after 15 minutes. Locally a request starts its own worker. Production: `deploy/supervisor/`.
- The waiting page updates by itself, shows the real stage, and has cancel and retry.
- Migration `2026_12_23_000005_track_itinerary_generation_state` applied to local MySQL (new columns on `generation_runs`, two statuses renamed, reversible). A copy of the table from before is in `storage/app/backups/`.
- The dates in `MySqlItineraryGenerationTest` had passed, so its trips were locked; it now uses future dates.
- Verification: 667 PHP tests pass and the earlier PlanningReferenceManagementTest transport one still fails; 55 JavaScript tests, 2 MySQL concurrency tests and the build pass. Checked in the browser on a throwaway copy of the MySQL database: Bandipur 1 day, Pokhara 3 days, Lo Manthang 7 days, Kathmandu 2 hours, automatic display, waiting notice, cancel, queue deadline, retry, activate and reopen.
- See [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md).

## 2026-12-23: Site header and navigation on Explore

- Explore now has the same header and navigation as the other pages: the traveler header when signed in (shared as `components/workspace-header.blade.php`), the public one for guests and admins. The icon rail and separate top bar are gone.
- The place list and map fill the screen below the header. "Full map" is a tab next to Explore and Saved choices on every screen size. On phones the menu opens over the page.
- Fixed on phones: "Show on map" and "Full map" opened a map that was off centre and partly grey, because it was drawn while hidden.
- PHP tests pass except the earlier transport one; 49 JavaScript tests and the build pass.

## 2026-12-23: Redesigned trek and package detail pages

- Three columns on wide screens: price and key facts, photos with tabs below (Overview, Map, Inclusions, Details), and an itinerary that scrolls on its own. Two columns on tablets, one on phones. At 1366x768 the Everest Base Camp page went from 6.2 screens to 1.4.
- Photos: one large and up to three small, a swipe slider on phones, and a full-screen viewer. Shared parts are in `resources/views/components/detail/`, `detail.css` and `detail-page.js`.
- "Show on map" in a mapped route's itinerary opens the Map tab.
- Routes have no photos of their own, so they show catalog photos of places within about 1 km, or "No photos yet" (3 of the 5 unmatched routes).
- Not added because no data exists: booking or inquiry, equipment, safety advice, cancellation policy, FAQs, suitable audience.
- No database changes. PHP tests pass except the earlier transport one; 49 JavaScript tests and the build pass; checked in the browser from 375 to 1920 px wide on a throwaway SQLite database.

## 2026-12-23: Treks and packages on one page

- `/packages` ("Treks & packages") lists the packages plus the mapped routes no package describes; `/treks` redirects there. Day hikes have their own tab. One navigation link replaces two.
- 11 of the 16 mapped routes have a matching package (`config/trek_route_links.php` and `config/trek_references.php`) and now show once: the package page carries the route map, stages and "Plan this trek". The other 5 keep their own page.
- Both detail pages show the same facts in the same order, with "Not listed" for gaps. No values were invented.
- Nothing was removed from the database: trip planning, maps and two saved trips depend on the mapped routes.
- Admin: one "Treks & Packages" menu item with tabs (Mapped routes, Packages, Import history). The two admin tables still have their own columns.
- Migration `2026_12_23_000004_link_duplicate_trek_packages` applied to local MySQL (sets 5 links).
- Verification: PHP tests pass except the earlier transport one; 49 JavaScript tests and the build pass; checked in the browser on a throwaway SQLite copy of the catalog.
- Gaps still open: only 12 of 82 imported treks have every day located, unmatched routes have no price, photos, lodging or meals, and many distances are missing.

## 2026-12-23: Trip lifecycle and the new My Trips page

- Why every trip said "Draft": nothing ever set another status. Why "Archive" was odd: it soft deleted, and completed trips had no state at all.
- One service (`app/Services/TripLifecycle.php`) now decides Draft, Upcoming, Current, Completed, Archived or Deleted. Upcoming, Current and automatic completion are read from the dates in the trip's timezone (both dates included), so no scheduled job is needed. Only draft, planned, manually completed, `archived_at` and `deleted_at` are stored.
- My Trips has Upcoming, Current and History tabs, with Drafts and Archived as secondary links, a cover photo from the catalog and one actions menu per trip. Delete and Mark completed ask for confirmation. Delete is a soft delete.
- Creating a trip makes it Upcoming (or Current). "Save as draft" or a trip with no destination stays a draft. A trip that is not a draft cannot be saved with an end date in the past. The create form now takes a name, a description and several destinations in order.
- Duplicate is back (FR-026), as part of this request: the copy is a draft. Itineraries, expenses and companions stay with the original; rest days and visit dates are copied only from an upcoming trip.
- Migration `2026_12_23_000003_add_trip_lifecycle` applied to local MySQL: old archived trips moved from `deleted_at` to `archived_at`, and drafts with a destination became planned (12 trips: 9 upcoming, 1 current, 2 completed). A copy of the trips table from before is in `storage/app/backups/`.
- Verification: PHP tests pass except the earlier PlanningReferenceManagementTest transport one; 49 JavaScript tests and the build pass; checked in the browser at desktop and phone widths on a throwaway SQLite database.
- Still missing: re-planning a current trip does not lock visits already done (FR-018). A trip completed by mistake cannot be reopened (duplicate it instead).

## 2026-12-23: Trip calendar (FR-024)

- A "Calendar" button on an itinerary opens a week grid of the trip days with each visit coloured by status. Picking a day lists its planned times, actual times and status. Read-only; editing stays on the itinerary screen. On phones the grid shows coloured bars and the day list shows the names.
- The calendar follows the current places: changes saved but not yet activated show straight away (with a note), and places removed from the trip's list drop off. No before/after comparison page (owner's decision).
- No database changes. Feature test added; checked in the browser at desktop and phone widths on a throwaway SQLite database. 614 of 615 PHP tests pass (the failure is the earlier transport one).

## 2026-12-23: Visit progress

- On the active itinerary each visit can be started, marked done, skipped or undone, with actual arrival and leaving times. A visit cannot be started or marked done before its day. Records go to `visit_records`, so done visits count in travel history.
- Progress moves to the new version when a re-planned itinerary is activated. Re-planning does not yet keep finished visits fixed in place.
- Duplicating a trip (FR-026) was built and then removed at the owner's request.
- No database changes. `REQUIREMENTS_TRACEABILITY.md` also corrected: expense tracking and print/PDF export were already built.
- Verification: 612 of 613 PHP tests and 49 JavaScript tests pass (the failure is the earlier PlanningReferenceManagementTest transport one); visit buttons checked in the browser on a throwaway SQLite database.
- Still missing: skip/delay replanning of only the affected part (FR-018), sharing, voting and notifications (FR-031 to 033).

## 2026-12-23: Local (Nepali) and foreign visitor package prices

- Registration and the traveller profile record nationality. Only the saved nationality picks the rate (the "Rates for" switch was removed). Guests and accounts without one see no package price. `traveler@smarttrip.test` is set to Nepali.
- Foreign visitors see the imported price. Nepali visitors see an entered local price, else a labelled estimate from `config/local_pricing.php`, else "not available". The foreign price is never converted into a local one.
- Local prices are entered in Admin > Imported packages or imported with `php artisan catalog:local-prices file.csv` (`--template` writes the file to fill in). Package budget filter, recommendations, trek cards and dashboard trek ideas follow the visitor type.
- Migration `2026_12_23_000001_add_local_traveler_pricing` applied to local MySQL (additive).
- The per-day estimate rates are assumptions to be confirmed with local operators; no Nepali trek package price was found online.
- Tests: the only remaining failure is the earlier PlanningReferenceManagementTest transport one.
- Attraction entry fees: `nepali_entrance_fee` added (migration `2026_12_23_000002`, applied to local MySQL). The planner, trip ideas, place page, map data and fee filters use it for Nepali travellers. Seven unpriced imported places received the fees recorded in `NepalVerifiedCatalogSeeder` (not re-checked online). A missing Nepali price falls back to the standard fee and says so.

## Package prices in other currencies (2026-12-22)

The packages list and package pages have a Currency menu (USD by default; NPR, INR, EUR, GBP, AUD, CAD, CNY, JPY). Prices are converted with Nepal Rastra Bank's daily rate (middle of buy and sell), cached 12 hours; the last good rate is used if the bank cannot be reached, and USD is shown if there is none. The budget filter uses the chosen currency. Saved prices are not changed.

## Route evidence removed from the plan (2026-12-22)

The "Travel legs and route evidence" section is gone from each day. Distance, time, price and "Not priced" still show between stops.

## Less text on each stop (2026-12-22)

The on-screen plan no longer shows "Planned" or "Why this stop" (owner's decision; the reasons are still saved and printed). The drag and remove icons sit beside the place name.

## Simpler itinerary editing (2026-12-22)

Each visit now has only two small icons: drag (or arrow keys) and remove. Drag onto a day in the side rail to move it there. The Up, Down, Day and Remove buttons, visit minutes and fixed start time are gone.

## Shorter stop warning (2026-12-22)

The long "Check before you go" box on each itinerary stop is now a small label that opens to show the details. The printed plan still shows the full text.

## 76 places marked reviewed with assumed values (2026-12-22)

On the owner's decision, for this student project: 76 temples, lakes and city parks in the local database are now "verified". **Nothing was checked.** Each was given assumed values (open 09:00-17:00 daily, free entry, a typical visit length, accessibility "not assessed"), and every source note says so. Travellers no longer see the "Check before you go" warning on them, so this must be undone or really reviewed before any public use. Museums, national parks, durbar squares, caves and ticketed temples were left unreviewed.

Undo: `php storage/app/private/demo_review.php undo` (the script and backup are local and not in git).

## Stuck itinerary requests (2026-12-22)

A Bandipur trip stayed "queued" because no `itineraries` worker was running. Its request was also made by the older planner, and Bandipur has no attractions within 15 km in the catalogue (only 14 of 3,661 active destinations have places of their own).

- "Try again" now replaces a request made by an older planner instead of queueing it again.
- The trip page says when a destination has no places, before anything is queued.
- Open: `catalog:promote-nearby --destination=Bandipur` can add 4 imported map places; nothing was added yet.

## Hybrid itinerary generation and package recommendations (2026-12-22)

Two separate pieces of work. Details: [ITINERARY_GENERATION.md](ITINERARY_GENERATION.md) and [SCRAPED_PACKAGE_RECOMMENDATIONS.md](SCRAPED_PACKAGE_RECOMMENDATIONS.md).

**Phase 1: itinerary generation**

- [x] Rank places by interests first, spread across them, with a reason on every stop
- [x] Use travel history and published packages as small ranking signals only
- [x] Pace as a maximum; drop, move or replace optional places instead of failing
- [x] Keep must-visit places, or show the exact reason one does not fit
- [x] Trips up to 30 days (`PLANNER_MAX_DAYS`) in segments, with travel days and one matrix per segment
- [x] Legs without a usable fare stay in the plan as "Not priced"
- [x] Queue limits aligned, failures logged, message after 30 seconds, "Try again" for a lost job
- [x] Tests

**Phase 2: package recommendations**

- [x] 9 ranked packages with reasons; popularity when nothing matches
- [x] Search, filters, "View all packages", save a package
- [x] Source name and last update as plain text on package pages
- [x] Tests

**Why long trips failed:** a fixed 14-day cap, one all-or-nothing schedule for the whole trip, no travel days, one shared routing matrix, and unpriced legs treated as a failure. No worker was processing the `itineraries` queue either.

**Changed decision:** the brief asks for the source website and update date on packages, so that part of "Source details removed from traveller pages" below no longer applies to packages. There is still no link, button or yellow notice.

**Database:** one new table, `travel_package_activity` (`php artisan migrate`; already run on the local database).

**Files:** new `app/Services/Planning/{AttractionRanker,PackageItineraryEvidence,SegmentSchedule,SegmentTravelMatrix,TripSkeleton}.php`, `app/Services/TravelHistory.php`, `app/Services/Recommendations/PackageRecommendationService.php`, `config/{planner,package_recommendations}.php`, the migration, two test files and two documents. Changed: the planning services, `GenerateItinerary`, `PreferenceScorer`, `ScheduleOptimizer`, `DirectedTravelMatrix`, `AppServiceProvider`, the itinerary, trip and package controllers, `TripDraftRequest`, `TravelPackage`, `routes/web.php`, `config/queue.php`, `composer.json`, the itinerary, trip form, package and privacy views, `itinerary.css`, `packages.css`, `guided-trip.js`, `itinerary-status.js` and existing tests.

**Verification:** 596 of 597 PHP tests and all 49 JavaScript tests pass. The one failure is the older `PlanningReferenceManagementTest::test_transport_choices_only_expose_configured_profiles_and_preserve_legacy_rows` noted in earlier entries. On a throwaway copy of the catalogue, with a local stand-in for the routing server, a 16-day Kathmandu and Pokhara trip was queued in the browser, showed the message after 30 seconds, was left alone by a default-queue worker, and was finished by the `itineraries` worker in 4 seconds. All 200 packages were reachable through "View all".

**Limits:** see the end of both documents. Requests queued before this change end with "please generate again" once a worker runs, because their engine version is old.

## Internal data-quality details hidden from travellers (2026-12-22)

Place pages, the explore map and trip pages no longer show readiness, quality score, verification or review status, or the missing-data checklist, and the two matching search filters are gone. Empty fields are left out. Travellers still get plain warnings: "Not listed; check before you go" for an unknown fee, "Check before you go" on provisional stops, and a note that a pin may not mark the entrance. Admin pages are unchanged.

## Source details removed from traveller pages (2026-12-22)

On the owner's decision, traveller pages no longer say where package, route or place data came from: no link to the operator's site, no yellow "imported / not verified" notice, and no source rows, links or sentences (packages, treks, trip plans, the printed plan, place pages). Admin still shows all of it. Kept because the licences require them: photo creator and licence, and the OpenStreetMap map credit.

## Imported travel packages published (2026-12-22)

All 200 imported packages were marked reviewed and published on the owner's decision with `php artisan catalog:publish-packages [--admin=email] [--dry-run]`. **They were published in bulk, not checked one by one**, so no reviewer is recorded; the previous state of each is in `admin_activity_logs` (`travel.package.bulk_published`). A later import still adds new packages as "Needs review", and flags changed ones as "Source changed" without overwriting them. This replaces the "unpublished" status in the import section below.

Admin: "Travel Packages" now has its own sidebar entry and a dashboard card with total and published counts.

## Minimal login and signup pages (2026-12-22)

The photo panel is gone from the login, register, forgot/reset/confirm password and verify email pages. They now show one white card centred on pale green, using only the `design.md` palette. The privacy/terms checkbox was removed from signup (owner's decision; acceptance was never stored), so signup now differs from `design.md` P-04. The privacy page and its footer link remain. Spacing is compact, and on short wide windows the signup fields sit in pairs, so signup fits without scrolling. Password hints sit above the input so a phone keyboard does not cover them, input borders are darker, and after a failed submit the cursor starts in the first field with an error. Other fields, validation and routes are unchanged. Files: `auth/register.blade.php`, `RegisterRequest`, `layouts/guest.blade.php`, `components/auth/field.blade.php`, `resources/css/landing.css`.

## Traveler interests (2026-12-22)

Added 15 interests (Culture & Heritage to Camping & Outdoor Activities) through `InterestTagSeeder`, shown in the profile and the trip form. The seeder is safe to rerun and never renames an existing tag. To add them elsewhere: `php artisan db:seed --class=InterestTagSeeder`.

`php artisan catalog:link-interests [--dry-run]` links attractions to these interests by category, with exceptions by place name. It added 235 links to 107 attractions; Garden of Dreams was skipped because its tags are admin-reviewed. It only adds missing links, so it is safe to rerun. The weights are editorial estimates, not verified facts. **No matching attractions yet:** Food & Culinary, Festivals & Events, Rural & Village Tourism, Camping & Outdoor Activities.

### Nepal Himalayan Hiker complete catalog import — 2026-12-22

**Scope:** every itinerary the site lists, stored as reference packages that an administrator reviews before travellers see them. Work is on **`sampada`**; nothing was committed or pushed.

**Source pages:**
- https://www.nepalhimalayanhiker.com/treks
- https://www.nepalhimalayanhiker.com/expeditions
- https://www.nepalhimalayanhiker.com/tours
- https://www.nepalhimalayanhiker.com/activities/cultural-tours (shows only 24 trips, so the rest of the list was read through `/treks?activity=cultural-tours` and `/tours?activity=cultural-tours`)
- `robots.txt` allows these pages and asks for a 1-second crawl delay. Requests were sent one at a time, 1.25 seconds apart. Listing pages read: 28.

**Import command:** `php artisan catalog:import-nepal-himalayan-hiker [--dry-run] [--category=] [--limit=] [--only=] [--refresh] [--replace-source] [--no-images]`. The live run used `--replace-source` on 2026-12-22 (run #3, 506 seconds). A full dry run came first.

**Import summary:**
- Treks discovered: 127 (82 treks plus all 45 expeditions, which the site lists there too)
- Expeditions discovered: 45
- Tours discovered: 73
- Cultural tour listings discovered: 56 (34 tours and 22 treks or expeditions, so not only a subset of tours)
- Unique packages imported: 200 (82 treks, 45 expeditions, 39 tours, 34 cultural tours)
- Duplicate URLs skipped: 125 repeated listing entries; 0 duplicate source URLs in the database
- Failed or blocked pages: 0 failed, 0 blocked, 0 skipped
- Itinerary days/stages imported: 2,336, in source order
- Second run without `--replace-source`: 200 unchanged, 0 created, 0 updated (run #4)

**Database changes:**
- Existing source records replaced or superseded: 7 `ref-*` rows in `trekking_routes` (ids 17–23) and their 101 stages were deleted; 0 superseded. They were unreviewed, unpublished and not used by any trip. Backup: `storage/app/private/travel-package-imports/backup-trekking-routes-20261222-121618.json` (not in Git).
- Kept unchanged: 16 curated routes with 72 stages, 9 trips, 13 trip destinations and the place catalog.
- Tables used: `travel_packages`, `travel_package_days`, `travel_package_images` and `osm_import_runs` (run history). `trekking_routes` was not used for storage because its rows feed the planner and maps and need coordinates.
- New migrations: `2026_12_22_000001_create_travel_packages_tables` (additive, applied to MySQL).

**Images and attribution:**
- Remote image references stored: 3,585 (1,957 different image URLs)
- Local images downloaded: 0. Photos load from the source site.
- Images skipped: 0 references rejected. No photo was copied; 226 references state no creator or licence, so a local copy is not permitted for them.
- Attribution stored: source page for every image; creator and licence for 3,359. Both the admin and the traveller pages show them, or say "not stated".
- Text is limited to short excerpts, because the site says "All rights reserved".

**Review and publication:** all 200 packages are "Needs review" and unpublished. Publishing requires a review first. Fields an administrator corrects are kept on later imports. A reviewed package whose source changed is flagged, not overwritten.

**Pages:** admin review is under Trekking Packages (tabs *Imported packages* and *Import history*). Travellers get `/packages` and `/packages/{slug}`, linked in the navigation. A published package also adds its price and link to the curated trek it is linked to (6 are linked). The older `catalog:import-trek-references` command now skips pages already held as packages.

**Verification:**
- PHP tests: 563 passed, 1 failed (564 tests, 4,344 assertions), run in three parallel groups. The failure is the existing `PlanningReferenceManagementTest` transport-profile test. New: `TravelPackageImportTest` (20) and `TravelPackagePagesTest` (8), using local HTML fixtures only.
- JavaScript tests: 49 passed (`node --test tests/JavaScript/*.test.js`; `npm run test:ui` does not expand its file pattern on this Node version)
- Blade cache: OK
- Frontend build: OK (existing chunk-size warning)
- Git diff check: OK
- Browser: package list, package page, mobile width, admin list, review window, edit form and import history checked on a scratch copy of the data; no console errors.

**Limitations:**
- Unresolved stops: 1,554 stop entries in 158 packages match no catalog place. They keep the published name and have no coordinates.
- Missing fields: elevation gain and loss are never published (2,336 days). Also not stated: distance on 579 days, time on 468, lodging on 108, altitude on 7, meals on 1. They are stored as null and recorded per day. Nights are empty for the 26 one-day trips.
- Some long expeditions are published in fewer entries than days (Cho Oyu: 42 days in 20 entries). The pages say so.
- Prices, times and altitudes are the operator's own and have not been verified. Prices can change, so rerun the import before relying on them.
- Photos depend on the source site staying online.

## Landing, login and register redesign (2026-12-22)

**Scope:** New public home page and account pages, on **`sampada`**, not committed.

- **Landing (`LandingController`, `pages/landing.blade.php`, `resources/css/landing.css`):** photo hero with a trip form, benefits, region cards, temple cards, trek list, how it works, FAQ and a closing call to action. Photos come from `attractions.commons_image_url` and load from Wikimedia at a reduced width, without on-page credits (owner's decision). Trek facts come from `trekking_routes`. Cards whose photo is missing are left out; the hero, Kathmandu Valley and Pokhara fall back to `public/images/destinations`.
- **Trip form:** opens `traveler.trips.create` with destination, dates and travellers filled in. Guests log in or register first, then return to it (`App\Support\PostLoginRedirect`, limited to `/app/` pages). Invalid values in the link are ignored.
- **Account pages:** login, register, forgot/reset/confirm password and verify email share one layout (`layouts/guest.blade.php`) and one field component (`components/auth/field.blade.php`) with show/hide password and inline errors. The Laravel logo is replaced by a mountain mark, also used in the shared brand.
- **Fonts:** `@fontsource-variable/plus-jakarta-sans` and `@fontsource-variable/fraunces`, used only on these pages. Run `npm install` after pulling.

## Itinerary cards in a package-card format (2026-12-21, fourth pass)

**Scope:** Trip ideas, the trek catalog and My trips now share one card layout. It follows the trip cards on nepalhimalayanhiker.com/activities/cultural-tours (structure only; no text, images or CSS were copied). Work was done on **`sampada`** and is not committed.

**Card (`resources/views/components/trip-card.blade.php`, styles in `resources/css/trip-cards.css`):**
- **Header:** a 16:9 photo, or a drawn banner (mountains for treks and hikes, rooftops for sightseeing) when the catalog has no photo. The live data has no place photos yet. Badges sit top-left, the place bottom-left, and the day count bottom-right.
- **Body:** the title, then chips for kind, colour-coded difficulty (easy green, moderate amber, hard red), altitude and distance, then a three-line excerpt.
- **Footer:** a price or budget on the left ("From USD 1,449 per person", "Admissions NPR 1,200", "Estimated NPR 3,400", "Budget not set") and an action link on the right.
- **Unknown values:** they are left out, never guessed.

**Where it is used:**
- **Dashboard "Recommended for you":** now full width below Current drafts. The card shows its reasons under "Why this". It gets a *Top match* or *Saved* badge, a photo when the destination or one of its top places has a licensed one (with credit), and its own price fields.
- **Treks & hikes:** two cards per row beside the map. The price shows only from a verified reference package; otherwise the card shows start → end.
- **My trips:** cards show the trip's status and whether an itinerary is ready or still a draft. The footer shows the itinerary estimate or the trip budget, and the action is *View itinerary* when a version exists, otherwise *View trip*.

**Code:** `TripRecommendationService` cards gain `place`, `price`, `image` and `route_type`. `TrekController@index` passes verified package prices. `TripController@index` eager-loads destinations and the trek route, and finds each trip's active (else newest draft) version in one query. The now-unused `.recommendation-*` CSS was removed.

**Checks (2026-12-21):** Card assertions were added to `TrekPlanningSafetyTest` and `SightseeingTripPlanningTest`. `php artisan test --compact`: **530 passed, 1 failed (4,067 assertions)**; the only failure is the existing `PlanningReferenceManagementTest` transport-profile test. `node --test tests/JavaScript/*.test.js`: 49 passed. `view:cache`, `npm run build` and `git diff --check`: OK. I viewed the dashboard, the trek catalog and My trips (desktop and 375 px mobile) in the browser on a throwaway SQLite fixture with synthetic data. There were no console errors. The fixture was deleted afterwards.

## Trek references, trip recommendations, trek safety and itinerary export (2026-12-21, third pass)

**Scope:** Both trip types now run end to end through the existing pipelines, with web-sourced trek package references kept as reference data, a recommendation panel, a print/PDF export and admin review in the existing Trekking Packages module. Work was done on **`sampada`** only. Nothing was committed or pushed. No new planner, model family or dashboard was added: sightseeing still uses `ItineraryInput` → `ItineraryGenerator` (PreferenceScorer, Knapsack, GeographicClusterer, Nearest Neighbour, ScheduleOptimizer, 2-opt) → `ItineraryProposalWriter`, and treks still use `TrekPlanner` → `TrekItineraryWriter`. Trek data is never used for sightseeing plans.

**Database (additive only, applied to MySQL with `php artisan migrate --force`):** `2026_12_21_000001_add_trek_reference_import_fields`. `trekking_routes` gets `source_type` (curated / web_reference / manual), `external_id`, `linked_route_id`, `published_price` + `price_currency` + `price_basis`, `accommodation_summary`, `meals_summary`, `transport_summary`, `inclusions`, `exclusions`, `import_status`, `imported_at`, `source_hash`, `verified_fields`, `verified_by_user_id`. `trekking_stages` gets `title`, `description`, `activity`, `accommodation`, `meals`. `user_preferences` gets `preferred_trek_difficulty`. No rows were changed. `migrate:fresh` / `db:wipe` were not used.

**Trek reference import:** `php artisan catalog:import-trek-references [--dry-run] [--only=everest-base-camp-trek ...]` (`App\Console\Commands\ImportTrekReferences`, `App\Services\Treks\TrekReferenceImporter`, `TrekReferenceParser`, `RobotsPolicy`, `TrekStopLocator`, config `config/trek_references.php`). It fetches only the 7 listed packages from nepalhimalayanhiker.com (EBC, ABC, Annapurna Circuit, Poon Hill, Langtang Valley, Manaslu Circuit, Gokyo Ri). It reads robots.txt first (the site allows `/treks/` with Crawl-delay 1; the booking terms have no clause against automated reading, checked 2026-12-21), skips disallowed paths, waits max(2 s, crawl-delay) between pages, sends an identifying user agent and does not retry. The parser reads schema.org TouristTrip (name, price, currency, valid-through, region) and the page's facts and day items (route, highest altitude, km, hours, activity, meals, lodging, a short description of at most 320 characters, inclusions and exclusions). Values the page does not state stay null. Packages are de-duplicated by source URL or package id. New packages are stored unpublished with readiness `imported`, linked to the curated route, with one stage per published day in published order. Stops are placed only from curated trek stops, destinations or attractions with the same name; unknown stops stay unplaced. Unchanged pages are reported `unchanged`. Fields an administrator edited or verified (`verified_fields`) are never overwritten. A verified package whose page changes keeps its stages and is flagged `source_changed`. Runs are recorded in the existing `osm_import_runs` history (scope source `trek_reference`, counters, error CSV). Retry is hidden and refused (409) for these runs. A live `--dry-run` on 2026-12-21 parsed all 7 (EBC 14 days USD 1,449; ABC 17 days USD 1,152; Annapurna Circuit 18 days USD 1,386; Poon Hill 8 days USD 684; Langtang 10 days USD 820; Manaslu 21 days USD 1,602; Gokyo Ri 13 days USD 1,404). **Real import run on MySQL 2026-12-21 (import run #2, succeeded, 7 created, about 17 s):** all 7 are stored as `ref-*` rows, unpublished with readiness `imported`. Six are linked to their curated route. Gokyo Ri is not linked yet because the curated `gokyo-lakes` route is not in MySQL. Stops still unplaced: ABC days 8, 9 and 12 (Dovan, Jhinu Danda Hot Springs) and Manaslu days 5–8, 10, 11, 13 and 15 (Pewa, Krak, Serang Gompa, Hinang Gompa, Manaslu Base Camp, Tibetan border at Rui La). The other five have every stop placed.

**Curated data:** `database/data/nepal_treks.php` adds **Gokyo Lakes and Gokyo Ri Trek** (`gokyo-lakes`, 10 days, rest days at Namche and Gokyo). This is not yet imported into MySQL. Run `php artisan catalog:import-treks --only=gokyo-lakes` (it calls the walking router).

**Trek planning safety (`TrekPlanner`):** Stage order is never changed. Every stage needs placed stops, or generation stops with a reason. A hard route is refused when the profile asks for easy treks; any other route above the preferred level is planned with a visible difficulty warning. Days that raise the sleeping altitude by more than 500 m above 3,000 m get an altitude warning. When the trip has a spare day, the first overnight at 3,400 m or more gets an **extra acclimatisation day**, unless the route already rests there or the next day. Too few days is still refused rather than compressed. Lodging and meals come only from an **administrator-verified** reference package (matched to the route's days by overnight stop, in order). The day view, workspace and print show highest altitude, overnight, lodging, meals and "Daily cost: not estimated".

**Costs:** Three figures are kept apart: the **published package price** (verified reference only, per person and × travellers, in its own currency, *not converted*, because the app has no exchange-rate service), the **estimated independent cost** (sightseeing: the existing estimate; treks: "not estimated"), and **actual expenses** (link to the existing expense ledger). A double-counting warning appears when a package is shown. Sightseeing stops show "Entry fee: Unknown" instead of implying free. No prices, lodging or meals are invented.

**Recommendations:** `App\Services\Recommendations\TripRecommendationService` + `traveler/partials/recommendations.blade.php` on the dashboard ("Recommended for you", at most 6 cards, at most 3 per kind). It ranks with the existing `PreferenceScorer` using profile interests, indoor/outdoor preference, pace, preferred trek difficulty, past trip lengths, budgets per day, party size, trek share, saved places and visited places. Visited places are not excluded; they get a "been here before" reason. Each card shows destination or route, duration, difficulty, budget text (recorded admission fees in the traveller's currency, or the published package price), description, lodging when known, up to 3 reasons and **View itinerary**. When the traveller already has an equivalent trip, the card opens it. `POST /app/recommendations/plan` (`traveler.recommendations.plan`, throttled 12/min) reuses an equivalent trip instead of copying it, or creates a draft (today + 14 days, starts at the destination centre labelled "replace with your hotel"). The profile has a new **Preferred trek difficulty** field.

**Persistence and versions:** Unchanged. Proposals are saved as draft versions and activated explicitly (compare-and-swap on the active version). An identical repeated request returns the same run, so no duplicate version is written. Sightseeing edits create `manual_edit` versions; trek versions remain read-only.

**Export:** `GET /app/trips/{trip}/itineraries/{version}/print` (`traveler.itineraries.print`, owner-only through the existing policy, `Cache-Control: private, no-store`) and an **Export PDF** button on the itinerary page. It renders a standalone print-friendly page with a "Print or save as PDF" button. The page shows branding, title, route/destination, dates, duration, travellers, budget, a budget summary (estimate, published package and actual expenses kept apart), a page break before the day-by-day plan, per-day stop or trek tables with lodging, meals and daily cost, planning notes, source attribution, and `@page` margin boxes with the title and "Page X of Y". No PDF library was added.

**Admin (existing Trekking Packages module):** Filters for source (curated / web reference / manual) and review state (unverified / verified / source changed), a pending-review note and a Source column. The view modal shows source URL, package id, import status, price, lodging, meals, transport, inclusions/exclusions, locked fields, a **Missing** list (price, lodging, meals, unplaced stops, walking times, etc.) and a day-wise stage table with title, activity, description, lodging/meals and a "Stop not placed" badge. New actions: `POST admin/trekking-packages/{trek}/verify` (verify / return to review; verifying locks the current values) and `/publish` (publish / unpublish). Imported packages cannot be published until they are verified and every stop is placed. Returning one to review unpublishes it. The edit form gains price/currency/basis, lodging, meals, transport and the linked curated route; edited fields of imports are locked against re-import. All actions are logged in `admin_activity_logs`.

**Bug fixes found while testing:** The recommendation plan endpoint compared Carbon 3's float `diffInDays()` with `===`, so repeated clicks would have created duplicate trips, and the title would have read "1 days" for form input. Both are now cast to integers.

**Tests and checks (run 2026-12-21):**
- New: `TrekReferenceImportTest` (9: parser on a synthetic local fixture page `tests/Fixtures/trek-reference/fixture-ridge-trek.html`, robots rules, dry run writes nothing, import + run record, de-duplication, locked admin edits, source-changed after verification keeps stages, robots-blocked run, crawl-delay spacing, unknown keys, admin review/verify/publish gating), `TrekPlanningSafetyTest` (7: stage order + extra acclimatisation, no extra day when the route rests, refusals for difficulty, short trips and unplaced stops, difficulty warning, verified package lodging/meals/price separate from estimates, repeated request reuses the run and keeps the active version, print view owner-only), `SightseeingTripPlanningTest` (3: Kathmandu 2-day balanced, Pokhara 3-day relaxed with interests, Bandipur 1-day strict budget + print; no trek data in sightseeing), `TripRecommendationsTest` (4) and one profile test in `AccountPreferencesTest`. No test touches the live site or MySQL.
- `php artisan test --compact`: **530 passed, 1 failed (4,052 assertions)**. The only failure is the existing `PlanningReferenceManagementTest::test_transport_choices_only_expose_configured_profiles_and_preserve_legacy_rows` (500 instead of 422 from the routing API; not touched here).
- `node --test tests/JavaScript/*.test.js` (Git Bash): **49 passed**. `php artisan view:cache`, `npm run build` (existing >500 kB map-chunk warning only) and `git diff --check`: OK.

**Limitations / next steps:** Review and verify each imported package in Admin › Trekking Packages before publishing. ABC and Manaslu cannot be published until their unplaced stops are added as curated stops or destinations; then return them to review, re-import and verify. Import the curated Gokyo route (`php artisan catalog:import-treks --only=gokyo-lakes`), then set it as the Gokyo Ri package's linked route in the edit form. A re-import of an unchanged page does not add the link. Prices are never converted between currencies. Pace caps (3/5/8 places a day) remain upper bounds; feasibility decides the actual count. Recommendations are limited by sparse interest tags in the live catalog (one active tag). "Page X of Y" in the print view needs a browser that supports CSS page margin boxes (Chrome 131+); other browsers print without page numbers. Trek versions are still not manually editable.

## Admin UI redesign with modal-based management (2026-12-21, second pass)

**Scope:** Replace the admin interface built earlier today with a cleaner design: white/light-grey workspace, a green sidebar, coloured stat cards, outline icons and modal-based add/edit/view. Work was done on **`sampada`** only. Nothing was committed or pushed, and no traveler view, route or behaviour changed.

**Design system:** Palette in `resources/css/admin.css` (sidebar `#087F5B`, active nav `#20A66A`, primary button `#16834A`, accents turquoise `#20BFA9` = transport, blue `#36A9E1` = destinations, yellow `#FFC857` = attractions, coral `#F07855` = trekking, background `#F7FAF7`, text `#26352F`/`#788078`, borders `#E7E9E3`). Inter typography, no background photos or decorative images. Reusable Blade components in `resources/views/components/admin/`: `icon` (inline Lucide-style outline SVGs, no package), `topbar`, `page-header` (title, description, actions, success toast, error alert), `stat-card`, `badge`, `empty-state`, `search-bar`, `select`, `field`, `row-action`, `modal`, `modal-footer`. Shared pager: `admin/partials/pagination.blade.php`.

**Shell:** `layouts/admin.blade.php` holds the sidebar (`components/admin-sidebar.blade.php`, with icons, sections Overview / Platform management / Data & operations / Insights / Configuration, administrator block and the page's only logout form) and a minimal top bar (menu toggle, "Admin Console › section" context, avatar menu with name, email, role, account security and logout). Below 1024px the sidebar is a slide-out drawer (existing `navigation.js`). No notification icon was added because the app has no admin notifications.

**Dashboard:** "Welcome back, Administrator!", four DB-backed stat cards (Total Users, Total Destinations, Places & Attractions, Trekking Packages), Recent Users (5) and Recent Trips (5) tables with View All, Quick Links, and System Status limited to checks that are reliable (database, queue, cache read/write).

**Modal workflow:** `resources/js/admin-modal.js` (vanilla JS, native `<dialog>`). Links with `data-modal-url` load a server-rendered fragment (request header `X-Admin-Modal`; trait `App\Http\Controllers\Admin\Concerns\RendersAdminModals`, views `admin/modal-fragment` and `admin/modal-page`). Without JavaScript the same URL renders a full page. Modals close with X, Cancel, Escape or a backdrop click. Unsaved changes trigger a "Discard changes?" confirmation. Submit is disabled while saving. 422 errors appear beside fields with an alert. 403/419/429 show readable messages. On success the page reloads at the same URL, so search, filters and pagination stay. Destructive and maintenance actions use a separate confirmation dialog (`admin-confirm.js` now supports an async dialog, with a `window.confirm` fallback). CSRF and the existing `role:admin` + policy/Gate checks apply to every request.

**New routes (admin group):** GET `admin.destinations.create/show/edit`, `admin.places.show/edit`, `admin.trekking-packages.create/edit`; POST `admin.trekking-packages.store` and PUT `admin.trekking-packages.update` (throttled 30/min, `App\Http\Requests\Admin\TrekkingPackageRequest`, unique slug, new packages start as draft, changes logged in `admin_activity_logs`). Destination and place saves post to the existing `admin.geographic.*` store/update routes, so validation, provenance and OSM-sync protection are unchanged.

**Pages:** Users (search/filters, view modal; no password or token fields), Destinations (add/edit/view modals), Places & Attractions (destination/category/verification/readiness filters, view and quick-edit modals, link to the full planning editor, OSM provenance kept), Trekking Packages (add/edit/view modals, stages read-only in the view modal), Transport & Pricing (mode and rate add/edit modals; published fares read-only), Data Management (record counts, review queues, import runs with record/failed counts, error CSV and retry behind confirmation), System Monitoring, Reports & Analytics (4 totals, 30-day trip/user line chart in SVG, top destinations, breakdown tables), Settings (categories and interests editable in modals, read-only non-secret configuration). The old pages `admin/users/show`, `admin/trekking/show` and `admin/geographic/reference-edit` were replaced by modal partials. Reference editors keep the same field names and routes.

**Database:** No migrations and no data changes. `migrate:fresh` / `db:wipe` were not used. Browser checks ran against a throwaway SQLite fixture outside the project.

**Tests and checks (run 2026-12-21):**
- New `tests/Feature/AdminModalWorkflowTest.php` (15 tests): fragments for every modal route (guest redirect, traveler 403, no layout in a fragment, CSRF token and modal-form markup, working full-page fallback), listing pages use modal links, destination 422 JSON plus redirect that keeps the listing URL, trek create/update (traveler forbidden, invalid difficulty, slug, activity log), and place quick edit keeps fields it does not send. `AdminWorkspaceTest` and `WorkspaceAuthorizationTest` were updated for the new dashboard. New `tests/JavaScript/admin-modal.test.js`; `admin-confirm.test.js` gained 2 async tests.
- `php artisan test --compact`: **506 passed, 1 failed (3,721 assertions)**. The only failure is the existing `PlanningReferenceManagementTest::test_transport_choices_only_expose_configured_profiles_and_preserve_legacy_rows` (routing API returns 500 instead of 422; this work did not touch that code).
- `node --test tests/JavaScript/*.test.js` (Git Bash): **49 passed**. `npm run test:ui` from Git Bash fails with "Could not find '…\*.test.js'" because Node 20.10 does not expand the glob. The tests themselves pass.
- `php artisan view:cache`, `npm run build` (existing >500 kB map-chunk warning only), and `git diff --check`: OK.

**Sidebar simplification (same day, follow-up):** Removed the section headings (Overview, Platform management, etc.). Groups are now separated only by spacing. The active link is a single soft white highlight (no second colour and no left bar). Page and panel scrollbars are thin and light (`scrollbar-width: thin`). `AdminWorkspaceTest` now checks that the sidebar has no heading text and has 5 link groups. Admin feature tests (39) pass, and `npm run build`, `view:cache` and `git diff --check` are OK.

**Not done / limitations:** No user status/role editing (`UserPolicy` only allows self-updates; roles stay with `php artisan app:promote-admin`). There is no manual "add place" form: places are still added by promoting OSM source records. Trek stages remain import-only (`catalog:import-treks`). Saving a place or destination in a modal marks the sent fields as administrator-curated, the same as the full editor. Older geographic tool pages (catalog index/edit, quality, reviews, duplicates, sources) use the new layout but keep their earlier inner styling.

## Administrator dashboard and workspace replacement (2026-12-21)

**Scope:** Replace the old admin top-bar layout and three-number dashboard with a simple sidebar workspace and ten admin pages built on existing tables. Work was done directly on the **`sampada`** branch; nothing was committed or pushed. Traveler routes, layouts and authorization were not changed.

**Layout and sidebar:** `layouts/admin.blade.php` is now a standalone sidebar layout (fixed left sidebar on desktop, drawer below 1024px using the existing `navigation.js` toggle with Escape, outside-click and link-click closing). One component, `components/admin-sidebar.blade.php`, renders the menu from `App\Support\AdminNavigation` so the markup is not duplicated. Sections: **Overview** (Dashboard), **Platform management** (Users, Destinations, Places & Attractions, Trekking Packages, Transport & Pricing), **Data & operations** (Data Management, System Monitoring), **Insights** (Reports & Analytics), **Configuration** (Settings). The sidebar also shows branding, the administrator's name, *Account security* and *Log out*. Accessibility: `nav aria-label="Administrator navigation"`, `aria-current="page"` on exactly one link, visible text labels, keyboard focus outlines, and a labelled menu button with `aria-controls`/`aria-expanded`. The older geographic tools now open inside this layout and highlight their section (e.g. quality audit and imports → Data Management, reviews and duplicates → Places & Attractions, transport references → Transport & Pricing, category and interest references → Settings). Styling is in `resources/css/admin.css`: compact buttons, consistent cards and tables, light green secondary colors, no purple, no full-width buttons. The unused `components/admin-navigation.blade.php` was removed.

**Routes (all `auth`, `auth.session`, `role:admin`; inactive admins and travelers get 403):** `admin.dashboard`, `admin.users.index`, `admin.users.show`, `admin.destinations.index`, `admin.places.index`, `admin.trekking-packages.index`, `admin.trekking-packages.show`, `admin.transport-pricing.index`, `admin.data-management.index`, `admin.system-monitoring.index`, `admin.reports.index`, `admin.settings.index`. All new routes are GET. The only state-changing buttons added are the existing CSRF-protected POST routes `admin.geographic.quality.run` and `admin.geographic.duplicates.scan`, now wrapped in `data-confirm` forms (`resources/js/admin-confirm.js`). Existing `admin.geographic.*` routes are unchanged.

**Pages:**
- *Dashboard:* six real counts (accounts, active travelers, trips, destinations, curated attractions, trekking packages), the six latest users and trips, quick links, and system status (database, migrations, queue, failed jobs). All queries are counts or `limit(6)`.
- *Users:* paginated (20), search by name/email, role and status filters, trip counts, created date, details page with latest 10 trips. Password and remember token are never selected. Activation changes are not offered because the app has no web flow for them.
- *Destinations:* paginated (25), name search, type/province/status/visibility filters, parent, coordinates, attraction counts; *Edit* opens the existing destination form.
- *Places & Attractions:* two tabs that keep curated attractions and OSM source records separate. Search, category, verification and readiness filters, coordinates with coordinate source, OSM identity, source and license. Source records use `simplePaginate` to avoid counting 141k rows per page.
- *Trekking Packages:* name, difficulty, region, duration, start/end, published (`is_active`) or draft, with filters. Details list each stage with day, endpoints, distance, walking time, elevation and whether stored trail geometry exists. *View trail map* links to the existing trek map only for published routes.
- *Transport & Pricing:* modes with routing profile and supported state, pricing rules with effective dates, source notes and estimate/verified status, and paginated published route fares with evidence and source links. Editing uses the existing reference forms; routing and pricing logic is unchanged.
- *Data Management:* catalog counts, governance queues, import runs (status and record counters), latest quality audit, recent admin activity log, the two confirmed maintenance actions, and a read-only list of existing Artisan import commands. No command execution is exposed.
- *System Monitoring:* database ping and latency, migration status with pending files, queue connection and waiting jobs, failed jobs (exception class only), cache read/write test, storage writability, and provider configuration as hosts or configured/not configured. New read-only service: `App\Services\Admin\SystemStatusService`.
- *Reports & Analytics:* trips by status and type, users by role and status, popular destinations, transport modes selected, primary transport mode, and 30-day new accounts/trips. Each report has an empty state.
- *Settings:* read-only, non-secret application, session, infrastructure and planning configuration, plus links to the existing editable planning reference lists.

**Database:** No migration was required. All pages read existing tables. No data was changed, and `migrate:fresh` / `db:wipe` were not used.

**Tests:** New `tests/Feature/AdminWorkspaceTest.php` (20 tests): guest redirect, traveler and inactive-admin denial and admin access for all ten routes; exact sidebar sections and links with one `aria-current` link per page; legacy tools highlighting the right section; dashboard metrics from real records (soft-deleted trips excluded); user pagination, search, role filter and validation; no password hash or remember token in user pages; traveler POST to maintenance actions forbidden, GET returns 405, confirmation forms carry CSRF tokens, and an admin scan is logged; no app key, DB/mail passwords, MapTiler key, URL credentials, job payloads or exception messages on Settings, Monitoring or Dashboard; report aggregates and empty states; draft trek details; traveler pages (dashboard, trips, new trip, saved places, expenses, profile, account security, Explore, treks) still return 200 without admin navigation. `InterfaceNavigationTest` was updated for the new sidebar and the separate *Administrator account* nav. New `tests/JavaScript/admin-confirm.test.js` (2 tests).

**Results:**
- PHP `php artisan test --compact`: **491 passed, 1 failed (3,515 assertions)**. The failure is `PlanningReferenceManagementTest::test_transport_choices_only_expose_configured_profiles_and_pre…` (expects 422 from `/api/routes/calculate` when OSRM profiles are empty, gets 500). It comes from existing routing code (`RoutingRequest` validates against `preview_profiles`), which this work did not touch.
- JavaScript: `npm run test:ui` cannot start on this machine's Node 20.10 because it does not expand the `tests/JavaScript/*.test.js` glob. The same files run through the shell glob (`node --test tests/JavaScript/*.test.js` from Git Bash): **44/44 passed**.
- `php artisan view:cache`: passed.
- `npm run build`: passed (68 modules, existing >500 kB chunk warning).
- `git diff --check`: passed; new files have no trailing whitespace.
- Browser check: pages rendered for the local admin and served as static files at 1440px and 390px. The sidebar, active states, tables and the legacy quality page fit without horizontal overflow. The mobile drawer opened, set `aria-expanded="true"`, and closed on Escape.

**Limits:** User activation/deactivation, destination or trek editing beyond the existing forms, and transport fare editing are not available in the browser, because no safe existing flow supports them. Settings are read-only by design. Monitoring shows waiting jobs only for the database queue driver. `routes/web.php` still has a pre-existing Pint import-order warning. The two notes above about `npm run test:ui` and the routing test failure are pre-existing and need separate fixes.


## Map-first traveler workspace pass (2026-12-06, evening)

**Scope:** Make Explore, the trip overview (`/app/trips/{trip}`) and the generated itinerary (`/app/trips/{trip}/itinerary-runs/{run}` and `/itineraries/{version}`) follow one map-first layout, using `design.md` and the supplied `Wanderlog Inspo.docx` screenshots as reference. The existing workspaces were improved in place. No new pages, models, policies, validation, APIs, algorithms, migrations or seeds.

**Screens changed:**
- *Trip overview:* on screens 900px and wider, the rail, a compact planning panel (340–470px) and the Leaflet map fill the viewport height (`clamp(600px, 100dvh - 5.5rem, 1240px)`). The panel scrolls on its own and the map takes the remaining width. The header shows the dates, and *Open active itinerary* becomes the primary action once an itinerary exists. Saved stops are labelled **"Saved choices · not scheduled"**. They use outlined numbered pins in saved order and draw no route lines. Selecting a number focuses its pin and popup. Selecting a pin scrolls to the matching stop, highlights it and focuses it. Popups say "Saved choice · not yet scheduled" and include *Show in plan*.
- *Generated itinerary:* *Activate itinerary* moved into the page header. The map workspace now comes directly after the summary strip, and the trip estimate/breakdown sits below it. The panel header states "Active itinerary / Generated proposal · saved schedule". Each day still uses its own color for the rail dot, the agenda timeline and the filled pins. The day agenda keeps the saved arrival/departure times, visit length, travel legs and costs. Saved OSRM geometry is drawn as a solid line. A current OSRM preview, which is fetched only when the stored leg is `available`/`osrm`, is now **dashed** and described as "not saved". Estimated legs still draw no line. A map legend explains all four cases.
- *Phones and tablets below 900px:* a sticky 44px **Plan / Map** switch (the itinerary previously said "Day"). Tapping a stop shows the Map panel and resizes the map. A pin's popup *Show in plan* returns to the same day and stop with focus. The current selection and unsaved editor values are kept. When the map becomes visible, a popup that was opened while it was hidden is placed again.
- *Explore:* when a trip is selected, a trip summary shows the title and dates with *Back to trip overview* and *Open itinerary* links. A readability floor stops text going below 12px (attribution 11px) and controls going below 36px. Previously some labels and controls were 8–10px.

**Files:** `resources/views/traveler/trips/{show,itinerary,itinerary-workspace}.blade.php`, `resources/views/geographic/planner.blade.php`, `resources/css/{itinerary,planner}.css`, `resources/js/maps/itinerary-workspace.js`, `tests/JavaScript/itinerary-workspace.test.js`, `tests/Feature/{ItineraryGenerationTest,TripDraftWorkflowTest}.php`, `.claude/launch.json` (local preview entries for the app on port 8001 and the isolated fixture on 8811).

**Browser evidence:** Port 8000 on this machine serves a different project (`lms`), so it was not used. The real app on `localhost:8001` required a sign-in that was not completed, so verification used the existing guarded isolated fixture router `tests/Fixtures/step6-browser.php` on `http://127.0.0.1:8811`. That fixture uses a temporary SQLite database and a synthetic Kathmandu catalog. One synthetic two-day trip with three saved stops was added to that SQLite file only. The live MySQL database was unchanged before and after (6 trips, 3 itinerary versions). The itinerary was generated through the trip page's *Generate itinerary* button, with the fixture's faked OSRM. Observed results:
- OpenStreetMap raster tiles loaded (9/9 trip overview, 16 itinerary, 20 Explore desktop, 6–8 on phone after switching to Map).
- At 1440px the map was 741×628 beside a 461px panel.
- Number → pin and pin → card synchronization worked, with the card scrolled into view and focused.
- Day 1 / Day 2 switching changed the agenda and pins (green `#167c68`, purple `#8054b3`). It showed stored times such as 09:00–10:00 with a 60 min visit, and legs such as "1.401 km by road · 6.35 min · NPR 100.00 estimate". Lines were dashed previews, with the notice "dashed lines are current previews, not saved routes".
- At 375px, Plan/Map worked with a 375×636 map and kept Day 2, the selection and an edited 75-minute duration.
- At 390px, Explore's Map tab gave a 390×692 map with all 3 saved stops kept.
- No page-level horizontal overflow on trip, itinerary or Explore at 320, 390, 430, 768, 1024, 1280 or 1920px.
- A clipped mobile popup was found and fixed during verification.

**Checks:** JavaScript **37/37** passed, including new tests for choice pins, desktop pin → card reveal and the mobile *Show in plan* flow. Focused PHP (`ItineraryGenerationTest`, `TripDraftWorkflowTest`, `GeographicInterfaceTest`, `InterfaceNavigationTest`, `WorkspaceAuthorizationTest`) **83 passed / 1,022 assertions**. Vite build passed (62 modules, existing >500 kB chunk warning). Blade view cache, Pint on the changed tests and `git diff --check` passed.

**Limits:** The real signed-in trip (trip 6, active itinerary) was not inspected in the browser. Its 7 saved road legs are `available`/`osrm` with **no stored geometry**, so its map can only show dashed live previews if the configured OSRM responds. In the fixture, preview geometry is a synthetic straight line from the fake provider, not a real road. The fixture used no attributed photos, so image layout with real media was not re-checked. 768px tablets use the Plan/Map switch rather than side-by-side panels for trip and itinerary. Explore keeps its own rail shell rather than the workspace top bar.

## Wanderlog reference frontend pass (2026-12-06)

Reviewed the 19 screenshots and notes in the supplied `Wanderlog Inspo.docx`. The current itinerary now presents a compact trip rail, a day agenda with ordered visits and travel between them, and a large map beside the agenda on desktop. Summary figures, day colors, saved arrival/departure times, visit length, route evidence and budget details come from the existing itinerary records. On narrow screens, day/map controls and horizontally scrolling trip sections preserve access to the same content. The trip overview has a concise fact strip and section links. Long Explore place descriptions have a short preview and native expandable full text. Existing save, reorder, optimize, add-place, map selection and activation paths remain in use. The reference's booking, AI, reviews and collaboration controls were not copied into the product.

Changed `resources/views/layouts/workspace.blade.php`, `resources/views/traveler/trips/{show,generation-panel,itinerary,itinerary-workspace}.blade.php`, `resources/css/{itinerary,planner}.css`, `resources/js/maps/{itinerary-workspace,discovery}.js` and focused JavaScript tests. No schema, pricing, routing or generation algorithm changed. Verification: `ItineraryGenerationTest` **20 passed / 428 assertions**, `TripDraftWorkflowTest` **34 passed / 305 assertions**, **18 focused JavaScript tests**, Blade view cache, Vite build and `git diff --check` passed. A temporary static visual fixture using the built CSS showed no page-level horizontal overflow at 320, 390, 768 or 1440 CSS px; it was not a live authenticated itinerary or map-provider test. An authenticated saved itinerary and live map provider were not inspected in this pass. Per-place end-time input, optimization before/after comparison and full expense tracking still need separate functional work.

## Explore and Saved Choices panel cleanup (2026-12-04)

Reused the existing split map workspace and discovery/route handlers. The Explore panel now starts with a short purpose statement, a compact trip selector (for signed-in travelers), search and filters, then bordered place results with readable titles, status, location and actions. Existing search, map selection, optional itinerary date form and image attribution remain in each result. Saved Choices now has a concise heading and live stop count, a smaller empty state and compact stop rows. The stop label is its own element so long names wrap within the card while drag, remove and move controls share an action row. The route form and numbered markers are unchanged.

Changed `resources/views/geographic/planner.blade.php`, `resources/css/planner.css`, `resources/js/maps/discovery.js` and `tests/JavaScript/trip-drafts.test.js`. Verification: **34/34 JavaScript tests passed**, including add/reorder/route/remove; **20/20 GeographicInterfaceTest tests passed (245 assertions)**; Blade view cache, Vite production build and `git diff --check` passed. Inspected headless Chrome screenshots of the running public Explore page at 1365px and 500px, and the public Saved Choices view at 1365px. Signed-in visual inspection of populated saved stops remains pending; no route or search behavior was changed beyond stop markup.

## Explore / Map duplicate-tab repair (2026-12-04)

The Map tab was rendered at tablet and desktop widths even though the map was already visible beside the Explore or Saved Choices panel. At wide desktop widths selecting it had no distinct layout. The planner JavaScript also forced every tab to `display:flex` inline, overriding responsive visibility rules. Kept the map itself and its Search this area, Nearby, place selection and road preview tools; removed only the redundant wide-screen tab. A **Full map** tab remains at phone widths (760px and below), where the map is otherwise hidden and this switch exposes a genuinely separate map view. Marker-triggered `planner:show-map` switches panels only at that width. Resizing from phone full-map view to a wider layout resets the active panel to Explore and keeps the map beside it.

Changed `resources/views/geographic/planner.blade.php`, `resources/js/planner-workspace.js`, `resources/css/planner.css`, `tests/JavaScript/planner-workspace.test.js`, `tests/Feature/GeographicInterfaceTest.php` and this record. Focused geographic/trip PHP suite: **54 passed / 550 assertions**. JavaScript suite: **34 passed**. Blade cache, Vite production build, scoped Pint and `git diff --check` passed. Headless Chrome screenshots of the running public `/explore` page at 787px and 500px were inspected: the 787px page showed Explore/Saved Choices with the map and its controls beside them, while the 500px page showed the separate Full map tab. The JavaScript test verifies that map selection and resize change the active panel only at phone width. A signed-in interactive browser check remains pending.

## Phase 6 — guided Create a Trip form (2026-12-04)

**Requirements and existing design:** Read the SRD's FR-008/FR-009, itinerary inputs and AT-001/AT-002, `design.md` sections C-01–C-05 and the design palette, plus the current trip request/service, location search, transport reference data and generator. The existing edit form, trip-owned preferences, destination IDs, geocoded start/end points, day availabilities and generation queue were reused. The create route still renders the existing `traveler.trips.edit` view, now with a guided create partial; the legacy edit screen and unfinished-draft submission contract remain available.

**Implemented:** The create screen has three responsive steps for places, dates/party and preferences. Its twelve user choices are destination autocomplete from active destinations, geocoder-backed start and optional end/return, dates, daily hours, NPR budget, party size/type, interest chips, the six requested transport choices and rest-date chips. The form derives its title, city trip type, Nepal timezone, balanced pace and other hidden defaults. The primary planning mode is explicitly chosen from selected modes; alternative modes are saved in the existing trip pivot. The primary mode alone is used for the current itinerary snapshot and its fares. One additive migration stores `traveler_type` and `primary_transport_mode_id` on `trips`; no new table, controller or route was added. Rest dates become existing `trip_day_availabilities` rows and are excluded by the existing scheduler's `max_visits=0` rule. Light activities on rest days remain unsupported. The form saves a trip, then the trip page offers the existing Generate itinerary action; successful queue handoff was tested. It does not silently claim a feasible proposal or auto-start a job at create time.

**Validation and preservation:** Guided submissions require a resolved destination/start point, valid dates of at most 14 calendar days, a positive budget within the current generator's NPR 1,000,000 limit, a valid daily window, party size/type, an interest, and at least one allowed mode with a primary choice. Optional named end points require coordinates; return-to-start clears the end. Rest dates must be unique and in range, with at least one sightseeing day. The previous draft/API form still supports incomplete drafts. The existing edit form retains alternative transport selections when saving and exposes their planning mode and editable traveller type. Existing stop order, map, itinerary and cost code were retained apart from selecting the explicit primary mode during snapshot capture.

**Changed files:** `database/migrations/2026_12_04_000004_add_guided_trip_choices.php`, `app/Models/Trip.php`, `app/Http/Requests/Traveler/TripDraftRequest.php`, `app/Http/Controllers/Traveler/TripController.php`, `app/Services/{TripDraftService,Planning/ItineraryInput}.php`, `resources/views/traveler/trips/{edit,create-form,location-field,show}.blade.php`, `resources/js/{guided-trip,trip-locations,trip-editor,app}.js`, `tests/Feature/{TripDraftWorkflowTest,RoadTransportModeSeederTest}.php`, `tests/JavaScript/trip-editor.test.js`, and this file.

**Verification:** Guided create/validation/return-to-start tests passed (3 tests) and the focused trip/itinerary suite passed **53 tests / 721 assertions** before the final snapshot assertion and edit compatibility adjustment. An initial full PHP run found one obsolete create-screen assertion expecting the removed hired-car option; the assertion was updated. The final full PHP suite passed **440 tests / 2,968 assertions**, including the selected primary mode and rest-day flag reaching the generation queue. After the final malformed-destination guard and edit-mode preservation change, the targeted cases passed **2 tests / 50 assertions**. **33 JavaScript tests**, Blade cache, Vite build, scoped Pint and `git diff --check` passed. On the existing MySQL database, the additive migration ran; counts remained **4 trips, 7 modes, 0 itinerary versions**, and both new columns were verified. A static headless Chrome desktop render at 1440px was visually inspected; the 360px screenshot was cropped by Chrome's minimum headless viewport, so a true narrow-mobile/browser interaction pass is still pending. Geocoder responses and live itinerary feasibility were not browser-verified.

**Next:** Review the form in a signed-in browser at 320–430px and tablet widths, test live destination/geocoder selection, and verify generation against current catalog/provider data. Proceed to another phase only with approval.

## Transport routing and sequential scheduling scope (2026-12-04)

**Approved request:** The user requested transport, route distance/duration, visit timeline and estimated costs (headed “Phase 5” and called “Phase 7” in the request). This entry covers that technical slice only; broader generation algorithms, trip tracking, expenses and affected-segment replanning remain outside it.

**Existing functionality retained:** `ScheduleOptimizer` already calculated sequential travel, opening waits, visits, breaks and daily feasibility. `ItineraryGenerationRuns::edit` already preserved add/remove/reorder, locks, draft proposals and explicit activation. Car/taxi continued using the configured OSRM `driving` matrix and the existing Leaflet road preview. Seeded rate formulas and DoTM pending-import rules were retained.

**Implemented in this slice:** Added configurable `estimated_speed_kph` and `distance_factor` for walking, owned bicycle, motorcycle/scooter and public bus. `PlanningSnapshotFactory::estimatedMatrix` derives only an approximate distance/time from Haversine × factor and speed. Saved legs are marked `estimated`, have no geometry, and do not call the driving provider; only car/taxi/hired car retain genuine OSRM road evidence. A confirmed official bus route fare is considered only when actual routed distance exists; local bus estimates use destination-scoped rates and may cover an unlabeled trip endpoint within a configurable 25 km destination-center radius. No bus service or timetable is inferred. Duration and later daily start edits now pass through the existing exact scheduler and versioned edit writer; the sidebar shows arrival, departure, visit minutes, incoming mode/distance/time/cost/basis and daily totals. Reorder, add and remove still reschedule a proposal and retain the active version until activation. Single trip-wide transport mode remains; changing it in trip settings requires a new generation.

**Queue compatibility:** The engine revision is `transport-estimates-v3`; a job captured under the former revision will not silently run with the new travel calculations.

**Changed components in this slice:** `TransportMode`, `RoadTransportModeSeeder`, `PlanningSnapshotFactory`, `ItineraryRoadFares`, `ItineraryInput`, `ItineraryGenerator`, `ItineraryGenerationRuns`, `ItineraryProposalWriter`, the additive distance-estimate migration, itinerary editor/map JavaScript and Blade views, request validation/admin reference form, the transport/scheduling tests, and the roadmap/traceability/algorithm/transport/technical-decision docs. Earlier uncommitted Phase 2/3 and DoTM changes remain in the same worktree.

**Database and seed:** Applied only `2026_12_04_000003_add_transport_distance_estimates` and ran `RoadTransportModeSeeder` twice on existing MySQL. Before: 4 trips, 0 itinerary versions, 7 modes, 7 rates. After: the same counts, 7 distinct mode codes and 4 modes with estimate settings. No fresh migration, deletion or trip edit occurred.

**Verification:** Direct scheduler test proves stop arrivals 07:00, 08:30, 09:30 and departures 07:30, 09:15, 10:30; changing stop 1 to 60 minutes shifts later arrivals to 09:00 and 10:00; a 09:00 daily end is rejected. Feature tests verify a walking draft proposal with estimated legs and no OSRM request, changed duration/day start in a new saved proposal, mode speed/distance/cost differences, local bus price scope, existing add/reorder/lock behavior, per-passenger/vehicle price rules and seeder idempotence. The first full PHP run found one obsolete synthetic fixture without a `distance_type` marker; the fixture was corrected to match real OSRM responses. Final focused PHP run: **41 passed / 589 assertions**; final full PHP run: **437 passed / 2,896 assertions**. **32 JavaScript tests** passed; Blade cache, Vite build, scoped Pint and `git diff --check` passed. The pre-existing large MapTiler bundle warning remains. A browser check was attempted on the running `127.0.0.1:8000` server, but Computer Use stopped because it could not confidently determine Chrome’s current URL on Windows; therefore no interactive browser workflow is claimed.
After the final engine-revision change, the targeted revision, walking-estimate and duration-edit tests also passed: **3 tests / 74 assertions**; `git diff --check` remained clean.

**Limits:** No pedestrian/cycle/motorcycle path or bus stop/timetable dataset is configured. Straight-line detour factors and average speeds are explicit assumptions and may be poor in Nepal terrain/traffic; no geometry is drawn for them. Bicycle rental, bus waiting/transfer time, official current bus fares and actual expenses are outside this slice. A bus estimate does not verify service. Live provider coverage and the complete browser workflow remain unverified. See `TRANSPORT_MODES_AND_COSTS.md` and `TECHNICAL_DECISIONS.md`.

## DoTM official passenger fare extension (2026-12-04)

**Scope:** Extends the approved Phase 3 transport cost work. The DoTM fare finder exposes an inline JavaScript passenger array in server HTML, not an identified API. Its 280 route rows include direction, route/distance, previous and three category fares, but no effective or publication dates. A separate DoTM notice must be checked for each row before that row is usable as a current official fare.

**Implemented:** Added `transport_route_fares` with additive pricing provenance columns on itinerary segments/expense estimates; `TransportRouteFare`, `DotmFareImporter`, `ImportDotmFares` and `OfficialBusFareMatcher`. The importer validates the source, keeps immutable amount versions by content hash, is repeatable and retains old data on fetch/parse failure. Undated rows remain pending. Explicit reviewed IDs plus notice URL and dates can confirm individual rows. The itinerary pricing snapshot/matrix prefers one confirmed exact direction/category/date/route match for a destination-base intercity leg, with a routed-distance sanity check; otherwise it uses configured estimated rates where applicable. Local bus legs use only scoped local rules; unsupported/mixed legs remain unpriced. The proposal writer records source rule ID/type and evidence class. No live scrape occurs during generation. Public bus still has no usable transit routing profile, so this pricing path is not yet available to a real bus itinerary.

**Database:** Ran the additive migration on existing MySQL. Imported an official HTML snapshot from a downloaded local file twice: **280 created, then 0 created / 280 unchanged**. All 280 distinct source IDs are pending, none confirmed; 4 trips and 0 itinerary versions remained. A direct Laravel HTTP import failed with cURL 35; command logged the failure and retained 280 rows. No database reset or destructive operation ran.

**Tests:** Focused DoTM + itinerary + transport cost suite: **24 passed / 438 assertions**. A first attempt failed only because a new mixed-leg test supplied a 3-point input to a 2-point mock matrix; the fixture was corrected and the run passed. Import tests cover repeat import, changed-row history, pending/default status, malformed-source retention and logging, direction/date/category/ambiguity matching, official party pricing, fallback and local/mixed rejection. Final full PHP suite passed **433 tests / 2,831 assertions**. Scoped Pint and `git diff --check` passed. No live public-bus itinerary or notice-to-row certification was tested.

**Changed files:** `database/migrations/2026_12_04_000002_create_transport_route_fares_table.php`, `app/Models/{TransportRouteFare,TransportMode}.php`, `app/Console/Commands/ImportDotmFares.php`, `app/Services/Planning/{DotmFareImporter,OfficialBusFareMatcher,ItineraryInput,ItineraryRoadFares,ItineraryProposalWriter}.php`, `app/Data/DirectedTravelMatrix.php`, `tests/Feature/DotmFareImportTest.php`, and the current transport/progress/traceability/algorithm/technical-decision docs. Prior Phase 2/3 changes in this worktree are retained.

**Remaining:** Match individual rows to valid DoTM notices and effective dates before confirming any actual fare; restore/verify live Laravel HTTPS retrieval; verify regional local bus/taxi tariffs and mode-specific bus schedules. The configured bus profile remains unsupported and the normal category is currently the only trip-level selection. Await approval for any later functional phase.

## Current status — Phase 3 transport seed and pricing (2026-12-04)

**Approved scope:** The user explicitly requested transport-mode and estimated-cost seeding as Phase 3, superseding the prior roadmap's Phase 3 map slot. Only transport reference data, pricing calculation, related administration, tests and documentation changed. No itinerary stop sequence or map code changed.

**Completed:** Reused `transport_modes` and `transport_rates`; additive metadata migration; idempotent `RoadTransportModeSeeder` now provides walking, owned bicycle, motorcycle/scooter, private car, public bus and the existing Kathmandu taxi, with hired car retained. Existing Kathmandu planning seed calls this seeder instead of duplicating taxi setup. `TransportCostEstimator` uses routed distance, date/region-selected rate, fuel inputs, minimum/base and passenger/vehicle basis; itinerary expense estimates distinguish operating estimates. The admin reference form can revise prices, fuel assumptions, capacity, estimate status and indicative speeds. Untouched legacy car zero and taxi metadata are upgraded selectively; custom/inactive rates remain untouched. Unroutable modes have no driving profile.

**Database verification:** Ran `php artisan migrate --force` and `php artisan db:seed --class=RoadTransportModeSeeder --force` twice on the existing MySQL database. Before: 1 taxi mode, 1 rate, 4 trips, 0 itinerary versions. After each seed: **7 modes, 7 rates, 0 duplicate mode codes, 4 trips, 4 trip-mode links, 0 itinerary versions**. Existing trip links and the taxi ID/rate remain. No reset, fresh migration, trip edit or route rewrite occurred.

**Tests:** Focused transport/seeder/reference tests passed **22 tests / 209 assertions** after resolving two first-run failures (one obsolete expectation about storing prices for unroutable modes, one test run overlapping a source edit). The final full isolated PHP suite passed **429 tests / 2,801 assertions**. Blade view compilation, scoped Pint after formatting and `git diff --check` passed. No live route provider or browser workflow was claimed. See `TRANSPORT_MODES_AND_COSTS.md` for seeded amounts, formulas, sources and limits.

**Limits / next:** Prices are dated estimates, not official live fares. Walking, cycling, motorcycle and bus routing/timetables are not configured, so those modes are stored but cannot generate an itinerary. Bicycle rental, route-specific bus bands, larger-party vehicle allocation, hired-car prices and live route/provider validation remain pending. **Phase 3 is complete within its seeding/cost scope.** Await explicit approval for the next phase.

## Current status — Phase 2 trip setup and preferences (2026-12-03)

**Approval and scope:** The user explicitly approved Phase 2 implementation and required review of all five current project documents. Phase 1 audit/documentation is complete as recorded below. This Phase 2 work reuses existing trip, location-search and itinerary services; no migration, new table, provider or algorithm library was added. Later phases remain unapproved.

**Completed in Phase 2:** The trip form now starts with a practical name/date/budget/pace section and an initial destination selector; advanced trip type/timezone/budget options remain available in a details section. Searchable start and optional end fields keep coordinates hidden, with a selected geocoder result storing the coordinate pair. A traveler can save an unfinished draft with an unresolved named location and return later; editing a label clears stale coordinates. The trip form offers one supported road transport choice, including a blank draft choice, and warns on legacy drafts with several saved modes. Existing interests and their weights, party size, daily windows, date overrides and route intent remain editable. The trip overview shows setup blockers for destination, selected start/end, budget, exactly one supported mode, road-compatible trip type, 14-day limit and planning days per destination. It offers Generate only when these basic prerequisites are met and explicitly states that catalog, routes, fare and hours remain to be checked. Coordinates are no longer shown in the traveler overview. Existing `TripDraftService` persists trip-owned preferences and revisions; `ItineraryInput` passes interest weights to `PreferenceScorer`, while `ItineraryGenerator::days` applies pace caps of 3/5/8 visits per day. The preexisting ranking test proves interest changes can alter the top candidate. No scoring, routing or scheduling algorithm was changed in Phase 2.

**Partial and pending:** Basic setup readiness is not itinerary feasibility. Trip 3 still lacks eligible reviewed Bhaktapur/Dhulikhel places; provider/rate/worker dependencies remain. Budget flexibility is stored but both variants act as a generation cap. Only the configured driving road profile is available; walking, bicycle, motorcycle and service-aware bus remain Phase 4. Full SAW normalization and native PHP Dijkstra remain Phase 5. Traveler visited/skipped/delay actions and incremental replanning remain Phase 6. Live browser usability and a successful live multi-day itinerary for trip 3 were not verified in this phase. No tripmate participant authorization exists; owner-only policy remains in force.

**Changed application/tests:** `app/Http/Controllers/Traveler/TripController.php`, `app/Http/Requests/Traveler/TripDraftRequest.php`, `resources/views/traveler/trips/{edit,generation-panel,show}.blade.php`, `resources/js/trip-locations.js`, and `tests/Feature/TripDraftWorkflowTest.php`. **Documentation updated:** `docs/PROGRESS.md`, `docs/IMPLEMENTATION_ROADMAP.md`, `docs/REQUIREMENTS_TRACEABILITY.md`, `docs/ALGORITHM_DESIGN.md`, `docs/TECHNICAL_DECISIONS.md`; older `ALGORITHMS.md` and `DEVELOPMENT_PLAN.md` are preserved as detailed/historical references. One initial attempt to require selected coordinates on every draft save failed an existing generation fixture; it was removed because it broke unfinished drafts. One initial Pint check identified controller formatting and was fixed.

**Verification:** The final full isolated PHP suite passed **426 tests / 2,775 assertions**. The focused `TripDraftWorkflowTest|ItineraryGenerationTest` run passed **48 tests / 616 assertions**. Six targeted JavaScript tests passed for trip location and saved-stop behavior. Blade view cache, production Vite build, scoped Pint and `git diff --check` passed (existing large optional MapTiler bundle warning). These automated results do not establish live geocoding accuracy, OSRM service coverage or browser layout. **Phase 2 is complete within the stated scope. Next:** await explicit approval before Phase 3 place discovery and map work.

## Explore road preview scope repair (2026-12-03)

The user explicitly requested a narrow routing correction while the phased plan remains paused. Root cause: `discovery.js` silently prepended the trip's saved start coordinate and appended it again for a return trip, but the preview showed only numbered selected attractions. Trip 3's two visible places (Gaddi Baithak and Maru) are close together; the hidden start/return legs created the large loop in the screenshot. The Explore road preview now sends **only the numbered selected stops, in saved order**, to the existing OSRM route service. Trip start/end/return remain part of itinerary generation, not this optional stop-to-stop preview. The panel text and result label explain that distinction. Existing route renderer continues to draw returned OSRM road geometry and dashed marker-to-road snap connectors; no straight-line substitute was added. Live public OSRM query for the two saved coordinates returned 623.7 m and 158.2 s, with a 32.1 m snap at the first point (provider result at audit time, not a guaranteed future route). Changed: `resources/js/maps/discovery.js`, `resources/views/geographic/planner.blade.php`, `tests/JavaScript/trip-drafts.test.js`, and this entry. Verification: 12 targeted JavaScript tests passed, including return-trip preview with exactly two requested points and add/reorder/route/remove; 20 geographic PHP feature tests passed (242 assertions); Vite build and `git diff --check` passed. A live browser rendering of trip 3 was not performed in this repair.

## Explore stop card and place detail repair (2026-12-03)

The user explicitly requested this narrow UI repair while the broader phased plan remains paused. The stop warning was rendered as an implicit CSS-grid item in the 24px number column, making words wrap vertically. The place preview was inserted into the scrolling Explore column, taking space from results and becoming awkward after saving a stop. Moved place details to the existing map-side card, expanded it into a bounded scrollable popover with close control and optional image, and removed the left-column preview. Place names still select the marker and open details in-page; on mobile selection switches to the map. The action now reads **Add stop to trip** (or **Add stop** in preview mode) and reflects an already-added stop. The warning now occupies the full text column. Trip saving and revisioned stop order remain on the existing endpoint. Changed: `resources/views/geographic/planner.blade.php`, `resources/js/maps/discovery.js`, `resources/css/planner.css`, and this progress entry; preexisting edits in those same application files were preserved. Checks: 7 geographic JavaScript tests passed, 20 geographic PHP feature tests passed (242 assertions), Vite production build and `git diff --check` passed. A live authenticated browser session and visual layout at multiple viewport sizes were not available to verify; this remains a Phase 3 acceptance item. No Phase 2 or Phase 3 implementation beyond this requested repair was started.

## Current Phase 1 — SRD and map alignment audit (2026-12-03)

**Scope/approval:** The user requested audit and documentation only. No application code, migrations, schema or catalog records were intentionally changed in this phase. The supplied `Smart_Trip_Planner_Software_Requirements_Document.docx` v1.0 and `map.docx` are the requirements baseline. This new eight-phase approval sequence is in `IMPLEMENTATION_ROADMAP.md`; older numbered phases below are historical delivery records, not approval to start the new Phase 2.

**Findings:** The existing Laravel/Blade/MySQL application already has authentication/profile, trip drafts, searchable location inputs, saved/selected places, Leaflet discovery and itinerary maps, OSRM driving road previews, queue-based versioned generation, preference ranking, bounded grouping/ordering/2-opt, schedule validation, and proposal-based editing. These must be preserved. `TripDraftRequest` permits saving with unresolved locations, while `ItineraryInput` requires a resolved start, budget, exactly one supported mode, destination coverage and reviewed catalog/rates. A valid saved draft is therefore not necessarily generation-ready. The dedicated itinerary queue needs a worker (`composer dev` includes one). Earlier run #2 for trip 3 was processed and became infeasible because Bhaktapur and Dhulikhel had no eligible reviewed attraction; it did not create an itinerary version. This is distinct from the original queued state.

**Gaps:** Only `driving` is configured as an OSRM profile. Walking, bicycle, motorcycle/scooter and service-aware bus travel are not implemented. Taxi/private car/hired car/public bus labels share road geometry; bus road ETA is not a timetable. Weighted cosine interest matching and fixed factor weights are integrated, but full SRD SAW normalization/user-adjustable criterion weights are absent; convenience/pace factor values are not supplied to the current scorer. No native PHP Dijkstra implementation or production invocation was found despite graph schema tables. Saved plan editing supports drag, keyboard reorder, cross-day move, optional removal and time locks, but traveler visited/skipped/actual-time actions, delay/mode/time change replanning and explicit before/after preview remain incomplete. Map document's numbered, color-coded day cards/markers and list focus have code paths, but require integrated browser checks. The previous Explore same-page detail work is present as four **preexisting uncommitted** files and must be verified before claiming completion. `REQUIREMENTS_TRACEABILITY.md`, `ALGORITHM_DESIGN.md` and `TECHNICAL_DECISIONS.md` give component-level status and decisions.

**Phase 1 changed files:** added `docs/IMPLEMENTATION_ROADMAP.md`, `docs/REQUIREMENTS_TRACEABILITY.md`, `docs/ALGORITHM_DESIGN.md`, `docs/TECHNICAL_DECISIONS.md`; updated this file. Existing `docs/ALGORITHMS.md` and `docs/DEVELOPMENT_PLAN.md` remain as detailed/historical references instead of duplicating them. Four earlier dirty application/test files were left untouched.

**Actual checks:** `node --test tests/JavaScript/geographic.test.js tests/JavaScript/itinerary-workspace.test.js`: **11 passed**. `php artisan test --filter=ItineraryGenerationTest --compact`: **18 passed, 393 assertions** (SQLite test environment). Source/schema/dependency inspection was read-only. No Phase 1 live browser, new MySQL integration, real OSRM matrix, walking/transit provider, complete SRD acceptance suite, or successful trip 3 generation was performed. Existing tests are evidence for focused paths only.

**Next approval gate:** Stop here. The next proposed implementation is **Phase 2: trip creation and preference collection**, including a practical generation-ready path and proof that saved preferences reach and affect the scoring input. Begin only after explicit user approval. Catalog/routing dependencies and algorithm changes stay scheduled for their later approved phases.

## Road preview regression repair (2026-12-03)

- Root cause: numbered route markers were placed in a Leaflet `layerGroup`, but map startup called `getBounds()` on that group. `layerGroup` has no bounds API, so map initialization stopped before discovery attached search, selection, add, and route form handlers. The unhandled form submitted a GET to `/explore?profile=driving`, which reopened the default Explore view. Switched the route overlay to `featureGroup` and corrected its module import for direct JavaScript tests.
- The planner now restores the route panel when opened with `view=route` or the prior `profile` query parameter, selects the requested configured profile, and keeps the Explore tab available for searching and adding places. Numbered markers remain above clustered catalog pins. The existing trip selection and saved choices flow still uses the trip ID and revisioned stop endpoint.
- Verified 32 JavaScript tests, including marker bounds/startup, search request behavior, add → reorder → route → remove, saved order and stale revision handling, road geometry, and itinerary optimization tests. The 20-test geographic PHP suite passed with 242 assertions. Vite production build and `git diff --check` passed. The configured OSRM profile list currently contains only `driving`; another transport profile cannot be exercised without a supported provider dataset. These checks use fakes and do not certify live road availability or a full browser session.
- Changed for this repair: `resources/js/maps/markers.js`, `resources/views/geographic/planner.blade.php`, `resources/css/planner.css`, `tests/JavaScript/geographic.test.js`, `tests/JavaScript/trip-drafts.test.js`, and this document. The earlier pending route renderer and discovery changes were retained.

## Road transport choices (2026-12-03)

- Added private car (own vehicle), public bus and hired car as active road choices. The trip editor shows which choices have no reviewed fare on file; the account preference selector offers the same modes. Drafts can retain several choices, while itinerary generation still requires exactly one.
- Private car has a documented planner assumption of zero passenger fare. Fuel, parking, tolls and vehicle costs remain outside the cost estimate. Bus and hired car have no seeded fare, timetable or availability data. They can be selected in a draft, but generation cannot price them until suitable reviewed rates are entered. All three use the configured driving road profile; bus travel time is a road estimate, not a scheduled service time.
- Ran `RoadTransportModeSeeder` on the configured `smart_trip_planner` MySQL database after confirming its migrations. It now has four transport modes and two rates, including the existing Kathmandu taxi. The seeder preserves existing mode and rate edits on rerun and is included in `DatabaseSeeder` for new installations.
- Focused transport, default seed, account preference, Kathmandu seed and trip draft tests: **56 passed, 354 assertions**. Scoped Pint and PHP syntax checks passed. No live route or bus timetable was verified in this change.

## Step 7 — validated itinerary editing (2026-12-03)

Step 7 is implemented on the existing Laravel/Blade/MySQL/Tailwind/vanilla JavaScript/Leaflet/OSRM architecture. The itinerary and map remain side by side above 899px. The existing Day/Map mobile controls, stop/marker selection, saved road figures and OSRM-only geometry preview remain in use. No line is substituted for missing or unsupported routing.

- Explore offers an **Add to date** form for each curated attraction when a trip has an active or draft itinerary. It targets the latest editable version. Search results rebuilt by JavaScript have the same action. Imported source places have no add action.
- The itinerary workspace has pointer drag handles and keyboard-operable move buttons for attraction visits, including transfers between adjacent days. Optional visits can be removed; mandatory visits cannot. A time input locks a visit to a local start time. Unsaved moves stay local until **Save as proposal**.
- **Optimize this day** extends `ScheduleOptimizer` with a bounded adjacent-swap search evaluated by its exact, no-repair scheduling mode. All requested visits are retained. The existing dated constraints, fixed neighboring-day endpoints, required destinations, reviewed hours, visit durations, break windows, road continuity, fares and budget are rechecked. A failed edit returns a specific error and writes no proposal.
- `ItineraryGenerationRuns` checks trip revision, source-version revision, generation head, visit membership and optional-removal eligibility. It captures newly selected attractions through `ItineraryInput`, requests a supported road matrix with dated fares, validates the full schedule, and creates a succeeded run plus a `manual_edit` draft version inside one database transaction. `ItineraryProposalWriter` persists time locks and prior visit statuses. The active version changes only through the existing explicit activation action.

### Step 7 verification

- `php artisan test --compact`: **405 passed, 2,476 assertions**, using in-memory SQLite. New feature cases cover Explore add, edit/reorder, cross-day transfer, optional removal, successful and invalid locks, optimization without lost visits, budget failure, stale head/revision, mandatory-removal rejection, explicit activation/reload, and rollback when a child insert fails.
- `php vendor/bin/phpunit -c phpunit.mysql.xml --filter test_mysql_manual_edit_writes_a_draft_without_replacing_the_active_version`: **1 passed, 14 assertions** in a guarded randomly named MySQL test schema. It exercised the new edit writer, draft preservation, and later activation; it did not test concurrent MySQL edits.
- `node --test tests/JavaScript`: **29 passed**. Existing map tests cover selection synchronization and suppression of invalid or missing OSRM geometry. `npm run test:ui` itself failed on this Windows host because its wildcard was not expanded; the equivalent directory command passed.
- `npm run build`, scoped `vendor/bin/pint --test`, and `git diff --check` passed. Vite still warns about the pre-existing large optional MapTiler bundle.
- Real browser, guarded temporary SQLite fixture and local synthetic OSRM server: at **1440px**, the timeline and map appeared together, card/marker selection synchronized, and current road preview geometry plus distance/time appeared. From Explore, a fixture attraction was added to Day 2 as draft version 2 while version 1 remained active. A keyboard Return on a move button reordered visits; a 10:30 lock saved as version 3 and survived reload. An 08:00 lock displayed a specific conflict and saved no version. **Optimize this day** created version 4, which became active only after clicking Activate itinerary and remained active after reload. An explicit drag handle changed local order; reload discarded the unsaved drag.
- At **390px**, Day and Map controls exposed pressed states and switched visible panels; Day 2 markers appeared on the map, and selecting a marker highlighted its card after returning to Day. Document scroll width was 375px within the 390px viewport. The temporary app and synthetic OSRM servers were stopped. No configured application trip or catalog row was changed.

### Files and limits

Modified: `app/Algorithms/ScheduleOptimizer.php`, `app/Http/Controllers/GeographicController.php`, `app/Http/Controllers/Traveler/ItineraryController.php`, `app/Services/Planning/{ItineraryGenerationRuns,ItineraryInput,ItineraryProposalWriter}.php`, `routes/web.php`, `resources/views/geographic/planner.blade.php`, `resources/views/traveler/trips/itinerary-workspace.blade.php`, `resources/js/maps/{discovery,itinerary-workspace}.js`, `resources/css/itinerary.css`, `tests/Feature/ItineraryGenerationTest.php`, `tests/Integration/MySqlItineraryGenerationTest.php`, and this file. Added: `resources/js/maps/itinerary-editor.js`. `resources/js/maps/basemap.js` and `resources/views/traveler/trips/itinerary.blade.php` were inspected but did not need changes.

Optimization is a bounded local search and does not promise the globally shortest feasible route. Only attraction visits are editable; transport and rest events are regenerated by the scheduler. Current reviewed catalog/rate evidence and a supported OSRM matrix are required for each edit; unavailable routing blocks the proposal with an error. Road geometry remains a current preview rather than stored proposal evidence. Browser routing used a synthetic local OSRM response, so real Nepal road availability, concurrent MySQL edits, broad-device accessibility and production operation are unverified. No live migration, production seed, Git commit or push was performed. Separate workspace changes to `database/seeders/DatabaseSeeder.php` and a new `database/seeders/DemoTripSeeder.php` appeared during final verification; Step 7 did not modify or run them. Work stops after Step 7.

## Step 6 revision — itinerary-first planning (2026-12-02)

This revision supersedes the earlier Step 6 presentation-only boundary below. Initial planning no longer requires manually constructing a route or selecting every attraction.

- Trip setup offers readable location search/results using the existing free Nominatim service. Coordinates are captured in hidden fields; editing the label clears stale coordinates. Generation is the first action panel on the trip page, before settings and optional attraction choices.
- `ItineraryInput` discovers reviewed curated destination attractions automatically, preserves explicit mandatory/preferred/excluded choices, records catalog limitations, and uses the existing weighted scorer to shortlist within the road matrix limit. Destination coverage is reserved before filling remaining capacity by score. The catalog pool is bounded and distributed across destinations; it is not an exhaustive search. The generator's adapter revision changed, but no native planning algorithm was rewritten.
- Dates/day exceptions, daily hours, pace, interests, traveler count, budget and supported transport profile reach the existing generation services. Costs still cover reviewed admissions/road fares only. Flexible budgets remain capped at the entered amount, as stated in the existing assumptions. Five-person per-vehicle taxi estimates remain unsupported rather than assuming a fabricated second vehicle or price.
- The generated itinerary is the primary day/timeline + Leaflet map workspace. Geographic stop numbering restarts daily and excludes wait/rest blocks, which remain visible in the schedule. Itinerary cards, visited state, day colors, markers, exploration focus and mobile controls stay synchronized. Estimate breakdown is collapsible to give the plan more space.
- Matrix-only proposals now request current supported OSRM geometry for consecutive saved legs through the existing route API. Requests run sequentially for the selected day, with per-page promise reuse and existing backend caching. Current preview metrics are labeled separately; saved schedules/costs remain immutable. Missing/unavailable/invalid/unsupported or >1,000 km results show leg-specific explanations and no substitute lines. Long-result suppression is a presentation precaution, not a routing correction.
- Explore defaults to curated attractions with explicit raw source discovery. A selected trip initially scopes discovery to one of its destinations. Existing save-preference and revision controls are preserved, and users are directed to regenerate for feasibility validation. Images/descriptions are shown only where catalog fields exist. No new images, licenses, fees, durations or destination attractions were invented.
- Performance investigation found automatic bounds searches on every map pan, unconditional cluster loading for itinerary-only maps, and the absence of stored route geometry despite saved matrix figures. Panning now retains the search context; Search this area is explicit. Generated maps bypass clustering, retain one map instance and update day layers. The configured tiles and existing fallback/error behavior are retained. The existing optional MapTiler bundle still produces a build size warning.

### Data quality and reference-trip audit

Read-only MySQL audit (`php scripts/audit-step6.php`): 141,626 source places, all with in-range coordinates and category references; 20,856 explicit English aliases (other records may already have English native names), 434 descriptions, 3,963 raw hours values, 37 raw image tags, 16 Wikimedia Commons tags, 63 fee tags, four charge tags, and zero duration tags. Raw tags do not establish licensed usable photographs, reviewed prices or scheduling evidence. The source catalog has no dedicated reviewed fee/duration/image fields. The reviewed catalog contains one planning-ready attraction, Garden of Dreams in Kathmandu, with a description but no image. Pokhara and Lo Manthang have destination coordinates but no reviewed attractions in this database.

The requested reference is saved as Trip #1 (`trip to pokhara`), not Trip #3: December 9–11, 2026, five travelers, NPR 30,000, Pokhara + Lo Manthang, Kathmandu daytime metered taxi. Its Kathmandu start label has no coordinates. No saved reference settings were changed. It must first resolve the start, and reviewed destination attraction/fare coverage is insufficient to certify this itinerary. The five-person party is outside the existing per-vehicle fare adapter capacity. The UI explains these limitations rather than generating an unrealistic schedule.

Live public provider checks (`php scripts/verify-step6-providers.php`) attempted Kathmandu geocoding and Kathmandu–Pokhara / Pokhara–Lo Manthang road routing. Geocoding and the first road call returned provider-unavailable errors; the second road call was locally rate-limited. No real route geometry or new travel metrics were certified. Only ordinary geographic caches/rate controls could change; trip, attraction and itinerary data were not written.

### Verification

- Full PHP suite: **400 tests passed, 2,374 assertions**, in-memory SQLite. Includes automatic generation with no saved stops, preference propagation, interest-dependent ranking, multi-day rendering, preserved exclusions/mandatory choices, provider retries, scoped access and explicit missing-evidence/large-party failure cases.
- JavaScript: **29 tests passed** using PowerShell-expanded file paths. Includes supported/invalid/missing/long geometry, request coalescing, route failure errors, day colors/restarted numbering, card/marker selection, exploration scroll focus, visited markers, mobile state and explicit-only viewport searches.
- Production Vite build passed. Existing large MapTiler chunk warning remains. Scoped PHP formatting and `git diff --check` were checked.
- Real browser with the isolated `tests/Fixtures/step6-browser.php` harness: created a trip, selected a readable starting-location result, supplied dates/budget/party/transport/interests/pace/hours, and generated a three-day proposal without manually selecting attractions. It showed NPR 1,100 in synthetic admissions/road costs, numbered markers and synthetic OSRM previews. These are test responses, not real Nepal travel evidence.
- Browser verified day switching, card → marker and marker → card highlighting, Day/Map mobile controls, Explore context, and optional-attraction persistence with a regeneration prompt. Exactly one Leaflet container was observed. At widths **320, 390, 768, 1024 and 1440**, document width did not exceed viewport width. Desktop panels and mobile switching were inspected; error/warning console reads were empty. One browser synchronization timeout during navigation was recovered using a fresh test tab. No performance benchmark or broad-device certification is claimed.
- Existing MySQL reference data was read only. Test schema setup was confined to in-memory/guarded temporary SQLite. No production migration, seed, source promotion, saved-trip edit, commit or push was performed. The temporary browser fixture is retained for repeatable checks.

### Files changed

Backend: `app/Services/Planning/ItineraryInput.php`, `ItineraryGenerator.php`, `app/Http/Controllers/GeographicController.php`, `app/Http/Controllers/Traveler/ItineraryController.php`, `app/Services/Geographic/GeographicCatalogService.php`. Frontend: `resources/views/traveler/trips/{edit,show,itinerary,itinerary-workspace,itinerary-place,generation-panel,location-field}.blade.php`, `resources/views/geographic/planner.blade.php`, `resources/js/{app,trip-locations}.js`, `resources/js/maps/{map-manager,discovery,itinerary-workspace,itinerary-roads}.js`, `resources/css/{app,planner,itinerary}.css`. Tests: `tests/Feature/{ItineraryGenerationTest,SourcePlaceDiscoveryTest}.php`, `tests/JavaScript/{geographic,itinerary-workspace,itinerary-roads}.test.js`, `tests/Fixtures/step6-browser.php`. Audit tools: `scripts/{audit-step6,verify-step6-providers}.php`. Documentation: this file and `docs/ARCHITECTURE.md`. Pre-existing package manifest/lock and inspection-script edits were preserved.

Remaining limits: live provider availability, sparse reviewed Nepal attraction/fare coverage, missing licensed catalog photos, larger-party vehicle pricing, and the bounded candidate/matrix search. The saved reference trip cannot produce a verified realistic itinerary until the owner resolves the start and reviewed data/routing support exists. No Photon integration was needed. Step 6 work stops here.

## Step 6 — itinerary presentation workspace (2026-12-02)

Final checks: all 26 JavaScript tests passed, scoped PHP formatting passed, `git diff --check` passed, and the final production build passed.

Implemented the saved-itinerary workspace with a desktop itinerary/map split, date-based day controls, per-day green/purple/blue colors and restarted stop numbers, schedule and visit duration, saved road travel figures, daily expenses, optional catalog images/descriptions and muted completed visits. Existing proposal activation, diagnostics and itemized estimates remain available.

Attraction exploration uses the existing reviewed catalog service, scoped to the trip destinations and bounded to 100 active records ordered by recorded quality. Orange square exploration markers are distinct from round day markers. No missing images, descriptions, hours or durations are invented. Details links work; no placeholder Add to Trip action was introduced.

The existing Leaflet map manager and basemap are reused. Day changes replace layers on the same map and fit the active context. Cards select markers, markers highlight and scroll to cards, and an IntersectionObserver highlights exploration cards entering focus. Missing coordinates remain accessible in the list. Mobile Day/Map buttons expose pressed state and invalidate the map size after revealing it. Below 900px the panels switch; desktop keeps both visible with a bounded scrolling itinerary panel.

Valid stored OSRM LineString geometry is drawn in the day color. Missing, invalid, unsupported or unavailable geometry produces no substitute line. Stored road results above 1,000 km are withheld for review as a presentation precaution, not corrected or deleted. This threshold does not certify shorter routes. Step 5 currently stores matrix distances/durations without geometry, so its proposals display road figures and the explicit missing-geometry explanation. No routing requests, algorithm changes or new APIs were added.

Files modified: `app/Http/Controllers/Traveler/ItineraryController.php`, `resources/views/traveler/trips/itinerary.blade.php`, `resources/js/maps/map-manager.js`, `resources/css/app.css`, `tests/Feature/ItineraryGenerationTest.php`, and this document. Files added: `resources/views/traveler/trips/itinerary-workspace.blade.php`, `resources/views/traveler/trips/itinerary-place.blade.php`, `resources/js/maps/itinerary-workspace.js`, `resources/css/itinerary.css`, and `tests/JavaScript/itinerary-workspace.test.js`. Existing discovery planner/basemap behavior is reused unchanged.

Verification: itinerary feature tests passed (10 tests, 236 assertions) against the configured in-memory SQLite test database. Four new JavaScript tests cover geometry conversion, unavailable/invalid routes, a synthetic reported 1,524 km Lo Manthang–Jomsom case, day colors/numbering, completed markers, bidirectional selection, exploration scroll focus and mobile control state using DOM/Leaflet doubles. Production Vite build passed with the existing large MapTiler chunk warning. Full JavaScript suite was run by expanding test paths in PowerShell because the existing npm script's wildcard is not expanded on this host. Desktop/mobile CSS behavior was reviewed and interaction state tested; real-browser screenshots, visual overflow checks and keyboard/map provider checks remain unverified.

Reference limitations: no `map.docx` or `AGENTS.md` was found in the repository. The configured database read returned no Trip #3 or its itinerary versions, so no live Pokhara–Lo Manthang–Jomsom reference geometry could be inspected. The 1,524 km case is synthetic regression evidence only. No live migrations, seeds, itinerary mutations, commits or pushes were performed. Step 6 adds presentation only; route corrections, new recommendation logic and attraction promotion remain outside this change.

## 1. Where the project stands

The application has working account and role foundations, database-backed geographic services, a Nepal source-place catalog, administration tools, and a responsive map-first Explore workspace. English basemap labels are now configured and were verified in the browser.

**Traveler trip drafts and persistent attraction stops (Step 3) are implemented in code and verified in isolated storage.** Create/list/view/edit, reversible archive/restore, preference snapshots, selected/mandatory/preferred/excluded choices and ordered Explore stops are available. The trip-draft and reviewed-catalog migrations were subsequently applied to local MySQL on explicit user request; all 32 migrations are now applied.

**The reviewed-catalog and reference-management workflow is implemented.** Explore/source promotion from Step 1 is retained. The catalog now has one sourced Kathmandu pilot attraction, Garden of Dreams, alongside the existing **141,626 imported source places**. Administrators can manage the reviewed hours, admission prices, interests and transport references independently.

**Persisted road itinerary generation (Step 5) is implemented.** A traveler can generate a proposal from an owned draft, review the daily schedule, road legs, cost estimates and planning assumptions, then explicitly activate the proposal. The existing native algorithms run against a saved input snapshot. Activation checks the trip revision and expected active version. The Step 5 migration was applied to the configured local MySQL database on explicit request.

This current snapshot supersedes earlier checklist statements that catalog and map work have not started, that the GeoJSON migration is pending, or that no source data has been imported. Historical phase records remain below with their original verification boundaries. Phase numbering differs between older plans and the later separately approved "Phase 4 - Geographic Services"; use the capability status below to understand current completion.

## 2. What has been developed

| Area | Implemented behavior | Current boundary |
|---|---|---|
| Application foundation | Laravel 12, Blade, MySQL, Tailwind v4, Vite and vanilla JavaScript; landing/privacy pages and shared layouts | Existing repository extended; no frontend-framework rewrite |
| Authentication and access | Registration, session login/logout, reset-password flow, current-password checks, role middleware, policies, validation and sensitive-route throttles | Production reset-email delivery remains unverified; no new 2FA workflow |
| Accounts and preferences | Existing account workflows and weighted defaults; transport choices now require an active DB reference mapped to a configured provider profile | Live interest/transport catalogs are empty; unsupported legacy references remain stored but are excluded from new choices |
| Database foundations | Additive trip timezone/revision/coordinate fields, ownership relationships and geographic storage; schema constraints covered by tests | Many future planning tables exist without corresponding runtime features |
| Reviewed catalog and admin | Existing source promotion plus category/interest/transport create/edit/deactivate screens; sourced fees/currency/basis, durations, weighted interests, accessibility and coordinate review; structured schedules and explicit readiness reasons | One Kathmandu attraction and one local daytime taxi estimate were seeded. Broader operational coverage remains open. |
| Geographic providers | Explicit Nominatim forward/reverse search; OSRM road routing and directed matrices; bounded HTTP, cache/rate controls, request validation and provider-error handling | Configured driving profile does not establish walking, cycling or trekking support |
| Geographic discovery | Source and attraction search/filter/pagination, map bounds and nearby lookup, distinct details/selection keys, markers/clusters and fit/expand/location controls | Nearby distance is straight-line; requesting location still requires browser permission |
| OSM ingestion | Overpass import/sync with queued jobs; streamed Nepal PBF extraction/import/resume; bounded GeoJSONSeq import with identity/geometry/category validation, upserts and logs | GeoJSON source catalog and reviewed attractions are separate data paths; full PBF/Overpass live import acceptance is not established by synthetic tests |
| Local source APIs | `/api/osm/places`, search, autocomplete, bounds, nearby and detail endpoints; category/city/country filters and multilingual labels/search | Explore consumes these bounded APIs; source records cannot be saved as attraction IDs |
| Nepal destination seeding | Repeatable seeder for 20 sourced city/town locality records, preserving existing matches | Locality coordinates and seed provenance are not verified visitor entrances |
| Traveler trip drafts | Owned create/list/view/edit and reversible archive/restore; dates/timezone/party/budget, ordered destinations, interest/transport snapshots, local daily windows/overrides, route endpoints and server revisions | Dates required, maximum 90 days; budget/coordinates may remain unresolved; additive migration verified in isolation and subsequently applied on user request |
| Explore workspace | Existing search/map/road preview plus explicit draft selector, persisted attraction stops, remove and accessible order controls | Preview-only mode stays transient; source places require promotion, incomplete attractions carry readiness warnings; this is not a generated itinerary |
| English basemap labels | MapTiler SDK 5, explicit English language, Leaflet camera synchronization, attribution and map failure notices | Missing translations can retain local names; standard raster fallback retains its provider's language |
| Native planning engine | Six core classes, directed travel snapshots, minor-unit costs, reviewed availability snapshots and independently callable final validation | Used by the persisted road-generation workflow. Search is bounded and heuristic. |
| Itinerary generation and activation | Owned submission, durable queue and outcomes, saved proposals with daily stops/road legs/estimate lines and explicit activation | City and intercity road travel, selected reviewed attractions, itemized admissions and road fares. Step 5 storage is applied on local MySQL. |
| Supporting calculation | Native PHP Haversine distance implementation with tests | Geographic proximity is measured separately from supported road travel. |

Implementation references: [accounts](PHASE_3_ACCOUNTS.md), [geographic services](GEOGRAPHIC_SERVICES.md), [source import](OSM_GEOJSON_IMPORT.md), [PBF import](PBF_IMPORT.md), [map workspace](MAP_WORKSPACE_DESIGN.md), [algorithm contracts](ALGORITHMS.md).

## 3. Live database and import snapshot

The Step 5 implementation used in-memory SQLite, a separate SQLite file for the browser, and randomly named local MySQL test schemas. The later user-authorized migration and pilot seed are recorded below. Other counts farther down are historical checkpoints.

### Step 5 migration and Kathmandu pilot seed (2026-12-02)

- Applied `2026_12_02_120000_add_itinerary_generation_lifecycle` to local `smart_trip_planner` on MySQL 8.0.46. The migration ledger now has 33 entries. Checked the empty `generation_runs` table, the unique generated active-trip key, the queue connection and the original-column row digests of 15 scoped tables. The 36,446-byte scoped backup is at `storage/app/private/itinerary-generation/before-step5-20261202-192541.sql`.
- Ran `KathmanduPlanningSeeder` directly. It reuses the active Kathmandu destination and adds Garden of Dreams, a category, an interest, seven weekly-hour rows, a driving mode and a fare reference. The admission estimate uses the NPR 400 non-Nepali rate. The operator also lists NPR 150 for Nepali visitors. The one-hour visit allowance and the approximate street approach are planning inputs. [Venue hours and admission](https://gardenofdreams.org.np/contact/), [geotagged entrance photograph](https://commons.wikimedia.org/wiki/File%3AEntrance_to_the_Garden_of_Dreams%2C_Kathmandu%2C_Nepal_%28September_2026%29.jpg).
- The Kathmandu daytime metered taxi mode estimates NPR 58 plus NPR 60/km per vehicle. The Gazette specifies a flag-down and a per-200-meter charge. The planner converts that to a linear distance estimate and omits waiting and night rates. The mode's default fare lets travelers price local user-entered endpoints. Choose this mode for daytime Kathmandu Valley trips. [Bagmati Province Gazette, section 2](https://bizmandu.com/wp-content/uploads/2026/04/final-12.27-%E0%A4%AD%E0%A4%BE%E0%A4%A1%E0%A4%BE-%E0%A4%B8%E0%A4%AE%E0%A4%BE%E0%A4%AF%E0%A5%8B%E0%A4%9C%E0%A4%A8.pdf#page=2).
- The live seed was run twice. The second run left all seeded rows identical. Garden of Dreams passed the planning-readiness check, and the migration ledger showed zero pending migrations. Existing account, destination, source-place and trip counts were preserved.
- The focused seed test passed with 17 assertions. The itinerary feature regression rerun passed 10 tests and 228 assertions. In a separate SQLite database, the two-leg Garden of Dreams return trip used the configured OSRM provider, saved a proposal totaling NPR 573.98 and activated it.

### Migration follow-up: applied on explicit user request (2026-12-02)

Both `2026_12_02_104758_extend_reviewed_catalog_planning_metadata` and `2026_12_02_113206_add_trip_draft_selections_and_windows` were applied successfully to the configured local `smart_trip_planner` database on MySQL 8.0.46 at 17:44 Nepal time. There are now **47 base tables, 32 applied migrations and no pending migrations**. The new tables, reviewed metadata/selection columns, unique stop-order index and new foreign keys were checked after application. Existing-column row digests matched the pre-migration baseline for all 12 checked catalog/trip/destination tables. The independent source catalog remains at **141,626 places**. No accounts, trips or catalog content were seeded.

Before application, a 31,159-byte SQL backup of the 13 scoped affected/reference/ledger tables was created at `storage/app/private/trip-drafts/pre-migration-20261202-115834.sql` (SHA-256 `1ba8aa8ad818cec114fd0e7f569798cd4b01e3b89d5b1054740db553d60c3bc6`). It was restored into guarded separate schema `smart_trip_planner_migration_verify_76799f2e028d`; all scoped row digests matched. This is a scoped migration backup, not a full backup of the source catalog or account/session tables. The private `.verification.json` and `.applied.json` companion files record restoration and post-migration checks. No commit or push was performed.

The original Step 2 counts and no-write statements below describe that earlier checkpoint. This explicitly authorized migration follow-up supersedes their pending-deployment status.

The following values were checked read-only against the configured application MySQL database while preparing this report. Counts and stored import statistics were refreshed on 2026-12-02 inside a read-only transaction. No live migration, seed, import, category creation or promotion was performed. Step 1 used separate temporary SQLite storage and a generated MySQL fixture. Step 2 refreshed catalog/reference counts before and after implementation and used new isolated SQLite/MySQL fixtures; the live schema remains unchanged.

| Item | Verified value |
|---|---:|
| Application database base tables | 45 |
| Applied migrations | 30 at the Step 2 read-only checkpoint; reviewed-planning and trip-draft additive migrations are pending (32 files total) |
| Active destinations | 20 |
| Reviewed attractions | 0 |
| Reviewed attraction categories | 0 |
| Source places (`places`, exact row count) | 141,626 |
| Source place categories | 17 |
| Interest tags | 0 |
| Transport modes | 0 |
| Transport rates | 0 |
| Attraction interest associations | 0 |
| Structured weekly opening rows | 0 |
| Structured date-exception rows | 0 |
| Geographic destination/attraction import runs (`osm_import_runs`) | 0 |
| Source-file import logs (`osm_import_logs`) | 1; status `succeeded` |

The successful source-file log records:

| Import measure | Recorded value |
|---|---:|
| Source file | `storage/app/osm/nepal-places.geojsonseq` |
| Source bytes | 6,201,646,912 |
| Input records scanned | 18,490,400 |
| Eligible representations | 200,239 |
| Source places created | 141,626 |
| Existing representations processed as updates | 9,202 |
| Duplicate representations within batches | 49,411 |
| Irrelevant records skipped | 18,290,161 |
| Invalid records | 0 |

Import counters are taken from the stored log, not from reprocessing the 6.2 GB file during this report. Update and representation counters are not additional unique place counts. Successful source ingestion does not supply verified attraction fees, visit durations, opening hours or administrative containment. No completed PBF/Overpass destination-attraction import appears in the current run table; the successful GeoJSONSeq source import is a different path.

The discovery gap is now closed: [GeographicController](../app/Http/Controllers/GeographicController.php) chooses the source or attraction catalog explicitly. [OsmPlaceController](../app/Http/Controllers/OsmPlaceController.php) serves source search/bounds/nearby/detail data and `/source-places/{place}` pages. Attraction details and saved-place routes still accept attraction identities only.

## 4. Implementation details

### Latest change — persisted itinerary generation (Step 5)

- Generation validates a city or intercity draft with dates and daily windows, at least one planning day per active destination, a budget, a resolved route start, one supported road mode, and at least one selected attraction. It saves the revision and reviewed evidence, including fees, hours, coordinates, preferences and fare references. The run and its job are inserted together in the existing database queue. Duplicate submissions share a run while pending. An identical completed snapshot reopens its result. Failed runs can be requested again.
- Workers record queued, running, succeeded, infeasible and failed outcomes. The lease and claim token fence off duplicate and expired attempts. Geographic failures can retry up to three generation attempts. Missing reviewed evidence, unreachable roads, budget violations and unschedulable visits have separate diagnostics. Provider I/O, fare resolution and algorithm work take place outside persistence transactions.
- The worker prices supported directed OSRM matrix cells by itinerary date and expands reviewed cost bases to the party. It uses preference scoring, budget selection, geographic grouping, directed nearest-neighbor routing, scheduling and feasibility-gated 2-opt. The scheduler validates the final timeline against the captured constraints and actual directed leg costs.
- A successful write stores the proposal, days, stops, road legs, itemized estimates, algorithm measurements and route/catalog provenance together. It uses the existing itinerary tables, estimate and algorithm-run storage. The additive migration creates `generation_runs` and a nullable unique active-trip key on `itinerary_versions`. Existing endpoint stops serve as the relational references for start and finish legs.
- Opening a proposal or active itinerary uses saved rows. Activating a proposal checks current ownership, input revision and the expected active version inside a trip-row transaction. The previous active version is superseded only when another proposal activates successfully. Archived trips remain readable by their owner.
- Account deletion clears owned trips first, including archived drafts and generated versions, so the existing itinerary-author foreign key can be preserved.
- On a migrated environment, run `php artisan queue:work itineraries --timeout=75` alongside the web server. The Composer development script starts this worker as well.

### Previous step — native planning algorithms (Step 4)

- Added `PreferenceScorer`, `Knapsack`, `GeographicClusterer`, `NearestNeighbor`, `TwoOpt` and `ScheduleOptimizer`. Eligibility and authorization stay at the application boundary. The scorer explains missing evidence and contributions. The selector works against the remaining integer budget after required reserves.
- Grouping reuses Haversine for proximity and uses the directed travel matrix for capacity. Nearest neighbor preserves fixed endpoints and anchors during bounded search. 2-opt recomputes every directed edge affected by a reversal and requires the injected feasibility check before accepting it.
- The scheduler accounts for reviewed opening windows and closures, overnight hours, waiting, meal/rest blocks, locks, mandatory visits, directed travel, daily limits, endpoint obligations and full party cost. Its separate validator recomputes all constraints from the input and proposed timeline. Failures carry structured reasons and distinguish missing evidence from known violations.
- The snapshot factory adapts the existing OSRM table service, expands reviewed availability through the existing opening-hours service and converts DECIMAL storage strings to whole-party integer minor units. No schema changes or live database writes were made during Step 4.
- Defaults include 60 optional knapsack items and 50,000 retained states, 2,000 initial-route branch expansions, 50 2-opt passes and 3,300 reversals, plus 14 schedule days, 256 states per day per evaluation and 20 repairs. Full method contracts, observed search counts and heuristic limits are documented in [the algorithm design](ALGORITHMS.md).

### Previous step — traveler trip drafts and persisted stops (Step 3)

- Reused `Trip`, `TripPolicy`, the traveler dashboard and the existing four trip preference/selection tables. Added `/app/trips` create/list/show/edit/update, DELETE-as-archive and explicit restore; archived trips remain owner-readable and retain their settings/stops. Existing planned/ongoing/completed trips remain readable but cannot be changed through draft endpoints. The dashboard and My Trips navigation now link to real drafts and current trip data.
- Captured title/type, required ordered dates (1–90 days), IANA timezone, party size (1–100), optional nonnegative decimal budget and configured currency, budget flexibility, travel pace, ordered destinations, weighted interests, supported transport, daily local start/end times, dated planning/rest-day overrides and optional paired start/end coordinates/labels. An open route uses a fixed end when supplied; `return_to_start` uses the starting location and rejects a contradictory submitted end. Missing costs/coordinates remain unresolved, not free or fabricated.
- Creation locks the account row used by profile updates and copies currency, pace, indoor/outdoor preference, active weighted interests and the supported default transport into trip-owned storage. Explicit trip choices override these defaults. Inactive interests and unavailable/unmapped transport defaults are not offered as new choices. Later account edits never synchronize back into an existing trip. Omitted collections on partial submissions preserve existing trip choices; explicit empty collections clear them.
- Reused `trip_attraction_preferences.preference_type` (`must_visit`, `preferred`, `excluded`) and added independent `is_selected`/nullable `stop_order`. Mandatory choices must be selected and exclusions cannot be selected. Up to 50 attraction choices are accepted; duplicate IDs and invalid combinations are rejected. Reorder releases unique positions inside the transaction and preserves retained preference-row IDs/notes. Existing legacy priorities are preserved without inventing a selected order.
- Explore now requires an explicitly selected owned draft for persistence. The draft ID survives search/filter/catalog navigation and reload. Adds/removes/clear/order updates use CSRF-protected revisioned writes, retain excluded/preferences-only choices as appropriate, report failures and stop writes after a stale revision until reload. Mandatory stops require an explicit priority change on the trip page before Explore removal. The unsaved preview remains available when no trip is selected. Trip start/end locations are edited in settings; they are included in preview legs, and return previews close back at the start. The provider's existing 10-point preview bound includes endpoints; it does not limit storage to ten choices.
- Source places keep typed discovery identities and cannot enter the attraction selection table. Administrator promotion is required first; no automatic promotion or catalog mutation occurs. Active attractions with incomplete evidence can be draft choices, with the existing readiness reasons visible on the trip page/JSON and warnings in Explore. Existing deactivated choices can be inspected/removed; inactive preferences cannot become newly selected stops. No readiness flag claims dated itinerary feasibility.
- Every endpoint enforces active traveler role, ownership/policy and validated reference/input shape; submitted owner/status fields are rejected. Changes to settings or choices increment server-owned `input_revision` under a locked parent row with a conditional update. Equivalent no-op saves retain the revision. Update/stop/archive/restore requests with stale expected revisions return HTTP 409 without overwriting current data; HTML receives a recovery screen and JSON receives an error. Archive and restore also invalidate old revisions.
- Added only the missing storage in `2026_12_02_113206_add_trip_draft_selections_and_windows.php`: `trip_destinations` (ordered unique trip/destination), `trip_day_availabilities` (unique trip/local date), and selection/order columns with unique nullable trip/order on the existing attraction preferences table. Primary destination and ordinary daily times continue using existing trip fields. This migration is additive; rollback refuses loss of populated new data. **Neither it nor the pending reviewed-catalog migration was applied live.**

### Previous step: minimum reviewed planning catalog (Step 2)

- Added administrator create/edit/deactivate management for attraction categories, interest tags, transport modes and effective-dated rates. Existing source-category creation is retained through the same Form Request/policy/service boundary. Existing IDs/relationships are preserved; no delete endpoints were added. The navigation now exposes Planning references.
- Extended the attraction editor with weighted interest tags, nullable entry fee with explicit currency and per-person/per-group basis, visit duration, source/assumption notes, accessibility and coordinate provenance/verification. Blank fee remains unknown; explicit zero means known zero. Editing numerically unchanged coordinates preserves their source; changing coordinates resets verification unless explicitly supplied again.
- Reused weekly-hours/date-exception tables for multiple intervals, explicit all-day/closed rules, overnight closing, closure dates and special-date intervals. Server checks cover same-day, adjacent-day/week-wrap and date-exception overlaps. Reviewed hours require all seven weekdays, timezone, source and verification evidence. Draft/missing hours return unknown. Raw OSM text remains separate/read-only in the planning editor and is never interpreted as a reviewed schedule automatically.
- Added `OpeningHoursService` for dated local windows and `PlanningReadinessService` for structured missing-reason codes/messages. Readiness is visible in the admin list/editor, public attraction page and attraction JSON detail response. Date previews distinguish open, explicitly closed and unknown. Whole-date exceptions suppress incoming overnight spill; see [full schedule contracts](PLANNING_CATALOG.md).
- Transport modes require an explicit DB-to-configured-profile mapping. Unsupported/unmapped references remain stored but are excluded from traveler choices and rejected on preference writes. Only the existing configured `driving` profile is offered. Active rate inputs require relevant fare components, currency/basis, source notes and verification; overlapping active periods for the same mode/destination are rejected. A missing optional minimum fare remains null. No fare-calculation or FX engine was added.
- Added one necessary additive migration: `2026_12_02_104758_extend_reviewed_catalog_planning_metadata.php`. It adds nullable planning metadata/weights/profile/basis fields and expands schedule uniqueness by interval order. Existing rows, raw values, attraction identities, saved places and curated fields survive upgrade. Unknown legacy weights/hours stay unknown. Rollback refuses loss of populated new evidence or expanded schedule semantics. **The migration was not run on the live database.**
- Demonstrated three clearly labeled synthetic planning-ready attractions in one isolated destination, with an interest/category and a supported synthetic transport/rate reference. Every amount, duration and schedule in this fixture is test evidence only. No verified operational dataset was supplied or established by this step, so the live catalog was not populated.

Implementation/usage details: [PLANNING_CATALOG.md](PLANNING_CATALOG.md), [database increment](DATABASE_DESIGN.md), [attraction planning service](../app/Services/Planning/AttractionPlanningService.php), [readiness checks](../app/Services/Planning/PlanningReadinessService.php).

### Previous step: source discovery and administrator promotion

- Explore defaults to imported/unreviewed places. Category, source city/country and multilingual-name search are available; English labels are preferred without changing original names or tags. Attraction discovery retains its separate destination/category filters.
- Initial Explore pages use simple pagination (25 records by default). Source search and nearby responses are capped at 100 records; bounds markers use a maximum of 100, respect a smaller configured marker limit, and return pagination/truncation metadata. Source summaries omit geometry and raw tags. MySQL nearby ranking stays in SQL; the SQLite fallback examines at most 2,001 candidates and reports truncation.
- Source pages show original names, source fields, coordinates/provenance, OSM links, multilingual evidence and map markers. Imported sources have no direct save action. Where an active attraction with the same OSM identity exists, the page links to that attraction's detail/save workflow.
- Active administrators can search sources at `/admin/geographic/sources`, inspect `/admin/geographic/sources/{place}`, explicitly create attraction categories, and POST a reviewed promotion to `/admin/geographic/sources/{place}/promote`. Destination and active attraction category are mandatory, with no automatic city/category inference. A suitability confirmation is required.
- Promotion reuses the existing unique `(osm_type, osm_id)` constraint, source-row transaction lock and create-or-first conflict recovery. An existing attraction is returned unchanged, including curated values, assignment, visibility and provenance. New records preserve source identity/tags/freshness and a snapshot of original multilingual names, source record ID, version and timestamps; the source itself is untouched. Successful first promotion writes an administrator activity log.
- New attractions start with `needs_review`: catalog suitability review does not certify entrances, fees, visit durations or opening schedules. Unknown costs/durations remain null. Name, destination/category and coordinate fields are protected from later synchronization.
- Selection and marker keys use `source_place:{id}` versus `attraction:{id}`. Route-preview stops retain these typed IDs, including in route request metadata. Source detail URLs remain distinct from attraction URLs and saved-place actions. Stops remain transient; changing catalogs navigates/reloads and resets the preview.
- Existing Laravel/Blade/Tailwind/vanilla JavaScript, English MapTiler layer and Leaflet integration are retained. Existing OSM identity, metadata and audit tables suffice; no migration or new dependency is necessary.

### Previous change: English map labels (2026-12-01)

- Added the MapTiler SDK and configured the supplied browser API key in ignored local `.env`; the key value is intentionally omitted from this report.
- Set the basemap language explicitly to English, independent of the browser language.
- Kept Leaflet markers, clusters and road-route rendering, with explicit map zoom limits and a small adapter using public SDK camera/resize methods.
- Added lazy loading for the renderer and its CSS, required attribution, startup/error notices and the existing raster fallback.
- Browser verification in this chat showed Kathmandu, Bhaktapur, Lalitpur and Dhulikhel in English and working zoom controls.
- Added five JavaScript basemap tests covering English selection, raster configuration, missing-key behavior, initialization failure and disposal during asynchronous loading.

See [basemap selection](../resources/js/maps/basemap.js), [Leaflet integration](../resources/js/maps/maptiler-layer.js) and [configuration](../config/geographic.php). Keep the browser key restricted to the intended application origins in the provider account. This change affects basemap labels; it does not translate existing database place names.

## 5. What still needs development

| Feature | Current status |
|---|---|
| Imported-data consumption in Explore | Implemented with bounded source discovery and separate attraction view; live reviewed catalog still needs deliberate population |
| Complete reviewed catalog management | Minimum reference/planning editors, structured schedules and readiness checks are implemented; genuine sourced operational data and later score/specialized management still need review/population |
| Trip creation and editing | Owned draft settings, saved stops, generated proposals and activation are implemented. |
| Persistent route stops | Owned draft stops persist. Preview without a selected draft stays transient. |
| Personalized recommendations | Generation scores eligible selected attractions against trip-owned interests and reviewed evidence. Broader catalog recommendations are a later capability. |
| Budget-aware selection | Optional knapsack and final validation cover priced admissions and road travel. Genuine reviewed fares and wider trip costs remain open. |
| Optimized route order | Directed nearest-neighbor and feasibility-gated 2-opt are implemented. Curated graph routing is deferred. |
| Multi-day generation | Queued, dated road itineraries persist with reviewed hours, route legs, diagnostics and estimates. |
| Editable itinerary workspace | Readable saved daily plan and explicit activation are implemented. Validated timeline editing, stop locking and version comparison remain open. |
| Trekking and replanning | Some schema/source categories exist; verified stages, progress/disruptions and replanning behavior pending |
| Weather-aware alternatives | No implemented Open-Meteo planning integration |
| AI/natural-language assistant | No implemented assistant endpoint; Explore is currently search and discovery |
| Expenses and export | No completed expense tracking/report/PDF workflow |
| Production release | Full end-to-end acceptance, performance evaluation, production operations and handover remain outstanding |

## 6. Verification evidence

### Checks for Step 5 (2026-12-02)

| Check | Actual result and scope |
|---|---|
| PHP unit and feature suites | `php artisan test --compact` passed with 396 tests and 2,293 assertions. Tests used in-memory SQLite and covered successful persistence and reopening, immutable evidence, dated fares, infeasibility, missing fares, provider retry/exhaustion, manual retry, duplicate submission/delivery, stale revisions, cross-user access, lease fencing, and rollback of both proposal writes and queue insertion. |
| MySQL integration suite | `php vendor/bin/phpunit -c phpunit.mysql.xml` passed with 21 tests and 262 assertions. The focused rerun with the account-deletion regression passed as recorded below. |
| Controlled MySQL concurrency | `MySqlItineraryGenerationTest` passed with 47 assertions. Independent processes waited on the same InnoDB trip row, confirmed through `performance_schema.data_lock_waits`. Competing requests produced one run and job, duplicate deliveries produced one valid claim, and competing activations produced one success and one conflict. A draft edit under the same held lock invalidated both waiting approvals. The generated unique key rejected a direct second active version. The fixture also confirmed that the provider call ran outside a transaction and that account deletion removed its archived trip and proposals. |
| Browser journey | Chromium, a separate SQLite file, the real Laravel database queue worker and a local directed OSRM fixture. Created a draft, saved two places through Explore, observed queued and running states, opened the proposal and its sources, reloaded it, activated it, reloaded the active page and reopened it from the trip. The persisted fixture had one active version and NPR 700 in estimates. Checked the 390 px layout for horizontal overflow. |
| Frontend | `npm run test:ui` passed all 22 tests, including English basemap regressions. `npm run build` passed and retained the existing MapTiler chunk-size warning. |
| Formatting and configuration | Scoped Pint, `composer validate --no-check-publish` and `git diff --check` passed. |

**Limits.** This increment supports up to 14 days, one supported driving mode and one bounded matrix of up to 20 locations, including endpoints and overnight routing points. The entered budget caps the whole party's reviewed admission and road fares. Meals, lodging, permits and other spending remain outside the estimate. User-entered endpoints and cross-destination legs require a usable global fare. Destination coordinates are provisional overnight routing points. The app shows ordered road legs with distances, durations and fares. Live provider behavior, route-geometry display, operational catalog coverage, peak worker throughput, long-lived production workers and process termination during publication remain unverified. Lease takeover and late-result fencing were exercised by controlled tests. Transactional rollback was fault-injected in SQLite. Detailed itinerary editing, trekking, weather, AI, actual expenses and PDF export remain later work.

### Checks for Step 4 (2026-12-02)

| Check | Actual result | Boundary |
|---|---|---|
| PHP unit suite | **40 passed, 206 assertions, 0.138 seconds** | Includes existing Haversine cases. Compared 16 seven-item knapsack fixtures with all subsets and a three-stop directed route with all six permutations. |
| Full PHP unit/feature suite | **386 passed, 2,065 assertions, 91.267 seconds** | PHPUnit 11.5.58 on PHP 8.4.25. The default test configuration forced SQLite in memory. |
| Snapshot boundary fixtures | **3 passed, 23 assertions** | Included above. Covered exact decimal/party conversion, reviewed overnight availability and closure override, one faked directed OSRM request, 840 route seconds and a feasible 25,600-minor-unit schedule. |
| Formatting and whitespace | **Passed** | Scoped Pint and `git diff --check`. |

The directed 2-opt fixture improved from 25 to 7 seconds in four candidate reversals. A separate fixture vetoed a faster order when it conflicted with a mandatory visit's hours. The dated meal/return fixture validated its 2,080-minor-unit cost after three explored day states and zero repairs. Tests also covered unknown costs/hours/legs, fixed endpoint and anchor preservation, impossible plans, and independent detection of tampered timetable events. These are synthetic correctness checks. Live provider latency, operational catalog quality, production workload capacity and global route/schedule optimality were outside the measured scope.

### Checks refreshed for Step 3 (2026-12-02)

| Check | Actual result | Boundary |
|---|---|---|
| Full PHP unit/feature suite | **352 passed; 1,851 assertions; 14.07 seconds** | `php artisan test --compact`; SQLite in memory, including prior account/catalog/source regressions |
| Focused draft and additive-migration feature tests | **30 passed; 214 assertions** | Ownership/forged owner fields, guest/role/status boundaries, invalid dates/budgets/currency/coordinate pairs/windows/references, snapshots, duplicate stops, inactive choices, HTML clearing/XSS, archive/restore, stale edits and reload projections |
| Native MySQL draft upgrade/workflow | **1 passed; 27 assertions** | `php artisan test tests/Integration/MySqlTripDraftWorkflowTest.php --compact`; new guarded schema `smart_trip_planner_planning_test_afd3c6c7b8fe`, retained for inspection; legacy row/note preservation, rollback refusal/reapply, unique-order swaps, decimal budget, no-op saves, stale conflict and cross-user denial |
| JavaScript behavior suite | **22 passed** | `npm run test:ui`; four added cases cover persisted reorder/revision payloads, disabled boundary controls, stale-write preservation/lockout, source/duplicate rejection and return-preview endpoint legs |
| Production frontend build | **Passed, 56 modules** | `npm run build`; existing approximately 1.41 MB MapTiler chunk still emits the large-chunk warning |
| Formatting / whitespace | **Passed** | Scoped Pint and `git diff --check` |

### Step 3 browser workflow

Used a new guarded temporary SQLite database with synthetic traveler/catalog records, isolated file sessions/storage and a private Vite hot-file override at `http://127.0.0.1:8127`; no live database writes. Verified dashboard → create → view → edit, copied preferences, a destination, party/budget/coordinates, return intent and a dated window save/reopen. In Explore, verified explicit trip selection, add and remove persistence after reload, two-stop reordering after reload, and then saved mandatory/excluded priorities from the trip page. Archive showed the draft in My Trips as archived; restore retained its settings and both choices. Two browser edit tabs demonstrated a winning edit followed by the stale edit recovery screen, leaving the current title intact.

The form was visually inspected at 320px and 1440px without document horizontal overflow; the detail screen was also inspected at mobile width. A rapid all-width probing attempt returned mixed/stale dimensions and the browser later timed out; it is **not** counted as nine-width acceptance. The browser was recovered, 320px/1440px form checks repeated individually, and the temporary viewport override reset. All fixtures are synthetic. No new live routing-provider acceptance, dedicated DST or simultaneous multi-process concurrency acceptance is claimed. Existing route-preview tests cover endpoint intent and provider bounds; generation, optimization, scheduling and activation remain unimplemented. The temporary browser server was stopped after verification.

### Historical checks refreshed for Step 2 (2026-12-02)

| Check | Result | Boundary |
|---|---|---|
| Full PHP unit/feature suite | **322 passed; 1,637 assertions; 23.23 seconds** | `php artisan test --compact`; SQLite in memory and unique temporary storage/views, preserving live runtime/import locks |
| Native MySQL additive-upgrade / readiness integration | **1 passed; 29 assertions** | Latest generated schema `smart_trip_planner_planning_test_cb9a3b951e25`; legacy values/IDs/saved/tag associations, new interval capacity, safe rollback refusal/reapply and three ready synthetic attractions; no live schema writes |
| JavaScript behavior suite | **18 passed** | `npm run test:ui`; existing navigation, typed source/attraction identity and basemap regressions retained; new repeater behavior additionally exercised in the browser |
| Production frontend build | **Passed** | `npm run build`, 55 modules; the existing MapTiler renderer remains about 1.41 MB before gzip and triggers the large-chunk warning |
| Formatting / whitespace | **Passed** | Scoped Pint and `git diff --check` |
| Live catalog/reference state | **Verified unchanged above** | Read-only MySQL transaction before/after implementation; 30 applied migrations and no reviewed catalog/reference/schedule rows |

### Authorization and invalid-input checks

Feature tests cover active-admin policy access and guest/traveler/inactive-admin denial, reference creation/edit/deactivation/uniqueness, preserving inactive references on partial updates, unsupported transport choices/rates, negative/imprecise/scientific-notation costs, required rate components, currency/basis validation, inclusive rate-period overlaps and preserved scope on partial updates. Existing profile/account and Step 1 source-promotion behavior remain in the full regression suite.

### Costs, schedules and readiness checks

Tests distinguish null and zero fees, validate weights/durations/provenance, preserve omitted collections and saved/source/curated records, check split/adjacent/all-day/overnight windows and Saturday/Sunday wrap, reject overlaps/conflicting closure rules, exercise whole-date closures/replacements and exception spill, and require reviewed weekly/source/date evidence. A reviewed schedule cannot silently lose evidence without an explicit downgrade. Missing/draft hours remain unknown. SQLite and native MySQL upgrade tests preserve legacy rows without inventing weights or overnight interpretation; rollback refuses data loss. Readiness checks are demonstrated on the isolated three-attraction dataset and on incomplete evidence/inactive references.

### Editor save/reopen and desktop/mobile checks

Browser checks used a guarded temporary SQLite database, file sessions, isolated storage and a private Vite hot-file override at `http://127.0.0.1:8767`. Desktop at 1440px and mobile at 390px displayed the admin editors. Saved and reopened an explicit zero fee, changed interest weight, a second Monday interval, Friday overnight closing and a special-date closure. The raw OSM text stayed unchanged; the list/editor showed ready catalog evidence. The dated preview displayed the closure and Saturday's overnight carry plus daytime window. Verified mobile interval controls without horizontal overflow, only `driving` in profile choices, and transport-rate save/reload with its synthetic source notes. No JavaScript errors were recorded in the inspected editor logs. All writes stayed in this fixture; the temporary browser server was stopped after verification.

The browser dataset/fees/hours were synthetic, not real Nepal operating information. No live catalog population, full-country performance run, new live OSRM/provider acceptance, dedicated DST-transition acceptance, all-device/accessibility certification or multi-process concurrency run was performed. Catalog readiness does not calculate party costs, choose rates/FX, establish dated route feasibility or generate an itinerary. Those checks belong to later planning integration. Prior Step 1 import/basemap/browser results remain historical evidence for that increment, not additional rerun claims here.

## 7. Recommended next work, in order

### Priority 1 - Populate a small reviewed catalog deliberately

Source discovery/review and the minimum planning catalog/reference editors are complete. With the additive migrations applied in the earlier follow-up, use the readiness reasons to guide real content review. An administrator should review suitable sources in Kathmandu and one additional destination, create or select meaningful attraction categories, assign destinations explicitly, and enrich promoted attractions with sourced planning details. Verify destination containment and entrances separately from source city strings or representative map centers.

**Done when:** a small live reviewed dataset is deliberately prepared with clear source/uncertainty and enough verified planning details. This content work was not performed by the implementation task.

### Priority 2 - Complete the minimum planning data

The required minimum editors now exist and were exercised with isolated fixtures. Supply genuine database-managed interest/transport references and sourced visit durations, entry costs/currency/basis, hours/exceptions, accessibility and entrance provenance through those editors. Missing costs/hours need explicit treatment. Imported trekking POIs alone do not establish usable trekking stages or supported transport routes.

**Done when:** at least one small destination dataset contains enough reviewed information to exercise realistic budgets and day schedules, with source and uncertainty visible.

### Priority 3 - Traveler trip drafts and persisted stops: implemented

Completed and verified in isolated storage as Step 3 above. The Step 2 and Step 3 additive migrations were subsequently applied on explicit user request; see the migration follow-up above. Do not treat the browser fixture as operational catalog data. No generation or itinerary editing was added.

### Priority 4 - Implement and test the native planning routines: complete

All six classes are implemented. Deterministic fixtures cover missing routes, closed places, mandatory stops, budget limits and impossible plans. See [ALGORITHMS.md](ALGORITHMS.md) for the input contracts and measured cases.

### Priority 5 - Deliver the first complete generated itinerary: implemented

The traveler can create a draft, select places in Explore, generate a day-by-day proposal, inspect its costs and assumptions, activate it and reopen the saved plan. The implementation provides separate outcomes and diagnostics for infeasible runs and provider failures.

### Priority 6 - Finish itinerary editing, then extensions and release

Add validated stop reordering, locking, timeline/calendar views and version comparison. After the city-planning flow works end to end, extend it to verified trekking stages and progress/replanning, weather alternatives, optional AI explanations, actual expenses and PDF export. Keep bookings/payments outside the present scope.

Finish cross-role browser QA, responsive/accessibility checks, provider-failure and queue recovery tests, data-quality review, measured performance, production configuration, backups, monitoring, manuals and deployment instructions. Reuse the existing [incremental roadmap](DEVELOPMENT_PLAN.md); its older status paragraphs need reconciliation against this snapshot before starting another numbered phase.

## 8. Next deliverable after this step

Extend the Kathmandu pilot with a second reviewed attraction and additional dated fare evidence. Verify cost coverage and queue latency across realistic multi-stop routes before starting validated itinerary editing.

## Historical phase records

The records below describe earlier runs. Their counts, acceptance gates and database observations belong to those runs; the current snapshot and verification sections above take precedence for present status.

## Phase 1 record

| Required record | Outcome |
|---|---|
| Objectives | Inspect existing project; identify versions/config/auth/packages/reuse/gaps; run existing tests; prepare architecture/schema/algorithms/roadmap |
| Implementation plan | Read request/specifications/source; inspect installed environment; safe DB metadata attempt; existing tests/build/checks; documentation and diagrams |
| Files created | docs/ARCHITECTURE.md; docs/DATABASE_DESIGN.md; docs/ALGORITHMS.md; docs/DEVELOPMENT_PLAN.md; docs/PROGRESS.md; docs/PHASE_1_AUDIT.md |
| Existing source files modified | None |
| Generated artifacts | Ignored public/build assets from Vite; ordinary test/compiled-view/cache artifacts may refresh. These are not feature source changes |
| Database changes | None. No migration, seed, reset, rollback, drop, or data update against configured application storage |
| Completed functionality | Inspection/reporting/design only; recognized and retained existing auth, roles, profile, public UI and dashboard foundation |
| Test results | php artisan test: exit 0, 19 passed, 87 assertions, 29.48s; isolated SQLite :memory: forced by existing phpunit.xml |
| Build result | npm run build: exit 0; Vite build successful in 1.51s |
| Dependency/config checks | Composer manifest valid; installed platform requirements satisfied; PHP 8.5.13 / Laravel 12.74.0; npm top-level inventory successful |
| Route check | 15 non-vendor routes, limited to public/account/profile/dashboard flows |
| Database check | Failed authentication: SQLSTATE HY000 / driver 1045. Live engine/schema/migration state unverified; credentials omitted |
| Known issues | Bootstrap/Tailwind divergence; alternate unapproved schema; differing algorithm/weather/AI scopes; no planner services/models/policies/Form Requests; DB access failure |
| Acceptance evidence | Required documents exist, ERD and DFD included, requirements status distinguishes runtime/schema/proposal, actual checks recorded, no application feature code changed |
| Acceptance | User authorized the recommended Phase 2 baseline with "start phase 2" on 2026-12-01 |
| Next steps | Phase 2 completed below; subsequent phases remain individually gated |

## Phase 2 record

| Required record | Outcome |
|---|---|
| Objectives | Verify intended DB/server/schema, restore missing application storage, preserve source baseline, add shared planning metadata, demonstrate upgrade/rollback/backup recovery in isolated storage |
| Authorization | User instruction "start phase 2", 2026-12-01 |
| Implementation | Inspect server and missing DB; run real MySQL integration tests in generated disposable schemas; create missing smart_trip_planner using 24 original migrations; dump and restore baseline; apply two new forward migrations; verify live checks and metadata |
| Files created | Two 2026_12_01 planning migrations; tests/Feature/TripPlanningFoundationTest.php; tests/Integration/MySqlPlanningFoundationTest.php; phpunit.mysql.xml; docs/PHASE_2_DATABASE_FOUNDATIONS.md |
| Files modified | app/Models/Trip.php; docs/ARCHITECTURE.md; docs/DATABASE_DESIGN.md; docs/ALGORITHMS.md; docs/DEVELOPMENT_PLAN.md; docs/PROGRESS.md |
| Database changes | Created missing configured application DB; existing 24 migrations applied unchanged; added timezone, input_revision, route_type, end label, four DECIMAL coordinate fields, and four enforced CHECKs. Live totals: 40 tables, 423 columns, 26 applied migrations |
| Completed functionality | Persisted local trip planning context and precise optional endpoint snapshots; server-owned revision default; MySQL rejects incomplete/out-of-range pairs, reversed dates and zero revisions |
| Feature results | php artisan test: exit 0; 21 passed, 103 assertions, 9.98s |
| MySQL results | php vendor/bin/phpunit -c phpunit.mysql.xml: exit 0; 14 passed, 82 assertions, 89.896s; includes synthetic legacy-trip upgrade, isolated rollback and reapply |
| Other verification | Pint passed for all five changed PHP files; git diff --check passed; backup restored and all 40 baseline table rows/columns/indexes/FKs compared; separate MySQL compatibility probes passed |
| Backup | storage/app/private/phase2/before-planning-foundations-mysql8.sql, 65,145 bytes; metadata/recovery reports alongside it, ignored by Git |
| Known issues / limits | Actual server is MySQL 8.0.46, not older reported MariaDB. Old XAMPP dump client lacks caching_sha2_password support; installed native MySQL 8 client succeeded. SQLite intentionally skips MySQL CHECK DDL. No prior application records existed on this server; no historical database import was performed. New timezone names and revision increments await later input services |
| Acceptance evidence | Source baseline retained; connectivity operational; metadata defaults/precision verified; database integrity enforced on MySQL; old fixture values/ledger preserved; rollback limited to generated test schema; no application resets, live rollbacks or seeds |
| Next steps | Phase 3 was subsequently authorized by "start phase 3"; its completion record follows |

Verification schemas are retained for inspection; test helpers create only guarded random names and never drop databases. Details and repeatable test commands are in the Phase 2 report. Backup/restore probes do not certify future itinerary-version concurrency, which belongs to Phase 9.

## Phase 3 record

| Required record | Outcome |
|---|---|
| Objectives | Retain session authentication/roles, extract validation, complete profile/default preferences, add safe self-service password updates and current-resource policies |
| Authorization | User instruction "start phase 3", 2026-12-01 |
| Implementation | Six Form Requests; ProfileService and AccountSecurityService; User/Trip policies; InterestTag/TransportMode models and default relationships; supported currencies; profile/security forms; auth.session and sensitive-route throttles |
| Files created | Auth PasswordController; six request classes; two services; two policies; two reference models; config/travel.php; preference migration; password Blade page; three feature-test files; MySQL preference integration test; docs/PHASE_3_ACCOUNTS.md |
| Files modified | Four existing Auth controllers; traveler profile/dashboard controllers; User/UserPreference; routes/web.php; profile and two layout views; existing profile-test input; Phase 2 integration fixture boundaries; five maintained docs. Exact inventory in Phase 3 report |
| Database changes | Added user_interest_preferences (user/tag composite PK, DECIMAL weight, timestamps, cascade/restrict FKs and enforced 0..1 CHECK). Final live state: 41 tables, 428 columns, 27 migrations |
| Completed functionality | Supported currency defaults, weighted interests and active transport selection; current-password confirmation for email changes; password update for both roles; other-session/reset-token invalidation; active owner policies; escaped server-rendered forms |
| Feature results | php artisan test: exit 0, 59 passed, 368 assertions, 10.43s |
| MySQL results | php vendor/bin/phpunit -c phpunit.mysql.xml: exit 0, 15 passed, 104 assertions, 34.587s; preference upgrade, exact weights, FK/unique/CHECK enforcement and Phase 2 regression |
| Other checks | Pint passed; git diff --check passed; all Blade templates compiled; 17 non-vendor routes enumerated; private backup restored to separate schema and original data/column metadata matched |
| Initial defect found/fixed | Rendering test exposed mixed inline/block Blade PHP directives; normalized to block directives and reran successful rendering/full tests. Literal password input is explicitly hashed even if its text resembles a stored hash |
| Data preservation | Existing account and every original non-ledger row unchanged through additive migration; no account, role, catalog value or sample data was seeded or changed on the live database |
| Backup | storage/app/private/phase3/before-account-preferences.sql, 67,613 bytes; restore/migration evidence alongside it, all ignored private storage |
| Known issues / limits | Interest/transport choices await curated catalog data in Phase 5; no avatar upload/2FA/email verification added; production reset mail remains unverified; no full visual or final security audit claimed |
| Acceptance | Current account/role behavior retained; policies and forged-owner tests pass; validated defaults persist; invalid reset/current-password input cannot mutate passwords; real MySQL upgrade preserves legacy accounts |
| Next steps | Phase 4 was subsequently authorized; its implementation and remaining visual gate are recorded below |

## Requested addendum — local administrator and traveler seed accounts

Authorized separately after Phase 3 on 2026-12-01. The initial read-only check found one active traveler and no administrator. Added DemoUserSeeder and wired it into DatabaseSeeder for local/testing only. Configurable emails/passwords live in new config/seed_accounts.php, with optional variable examples in .env.example. Blank passwords generate independent random 24-character values, hashed for storage and printed only when a new account is created. Existing matching emails are never promoted, reactivated, overwritten or password-reset by seeding.

- Created: database/seeders/DemoUserSeeder.php, config/seed_accounts.php, tests/Feature/DemoUserSeederTest.php.
- Modified: database/seeders/DatabaseSeeder.php, .env.example, README.md, docs/PROGRESS.md.
- Database changes: two new accounts (admin@smarttrip.test as admin, traveler@smarttrip.test as traveler), plus balanced/NPR/mixed default preferences for the new traveler. No schema/migration changes. The original account's raw attributes remained identical.
- Actual local result: three accounts total, one active administrator and two active travelers. New credentials validated through the session guard; repeating the seeder left all three account snapshots unchanged.
- Checks: focused seeder suite 5 passed / 30 assertions; complete feature suite 64 passed / 398 assertions / 43.24s; Pint and git diff --check passed. An initial production-guard test encountered Artisan's confirmation prompt; it was corrected to test the seeder guard directly and then passed.
- Usage: php artisan db:seed --class=DemoUserSeeder. Optional SEED_ADMIN_EMAIL/PASSWORD and SEED_TRAVELER_EMAIL/PASSWORD customize first creation. No real passwords are committed to docs or configuration. Non-secret local verification is stored in ignored storage/app/private/account-seeding/verification.json.
- Acceptance: both requested roles are provisioned, passwords work, repeated execution preserves accounts, and production/default seeding cannot accidentally create these demo users outside the allowed environments.
- Next: this seeding request did not start Phase 4; the user subsequently authorized Phase 4 separately.

## Phase 4 record

| Required record | Outcome |
|---|---|
| Objectives | Replace Bootstrap with Tailwind while preserving the design, account flows, responsive navigation and accessible controls |
| Authorization | User instruction "start phase 4", 2026-12-01 |
| Implementation | Tailwind/Vite 4.3.5, CSS-first theme/component layer, grid/flex layouts, shared brand/workspace shell, route-aware current links, progressive vanilla-JS menus, normalized visible branding |
| Files created | resources/js/navigation.js; resources/views/components/brand.blade.php; resources/views/layouts/workspace.blade.php; tests/JavaScript/navigation.test.js; tests/Feature/InterfaceNavigationTest.php; docs/PHASE_4_TAILWIND.md |
| Files modified | package.json/lock, vite.config.js, resources/css/app.css, resources/js/app.js, existing Blade views, branding assertion in PublicLandingTest, README and five maintained docs |
| Database changes | None; 41 tables and 27 applied migrations remain. No account credentials changed |
| Completed implementation | Tailwind themes/components across current pages; Bootstrap and Popper removed; mobile menu state/Escape/outside/link close/focus return; no-JS visible navigation; skip links, focus/reduced-motion rules and password-toggle labels |
| PHP checks | 67 passed, 418 assertions, 57.36s; Blade compilation passed; Pint passed for changed tests |
| JavaScript/build checks | 5 navigation behavior tests passed; JS syntax and production build passed; npm install/uninstall audits reported zero vulnerabilities |
| Browser checks | Not completed: browser connector timed out twice; native Computer Use then stopped because it could not establish current browser URL with confidence to enforce policy. No screenshot/width/overflow/visual pass is claimed |
| Known issues / acceptance | Implementation and automated checks complete; visual acceptance at all required widths remains pending. Event doubles and rendered HTML do not establish native browser behavior or visual conformance |
| Next steps | Stop for review; finish browser visual checks before treating Phase 4 as accepted. Phase 5 remains unstarted and requires approval |

## Phase record template

For each approved phase append:

```text
Phase and approval reference/date:
Objectives:
Implementation plan and actual implementation:
Files created:
Files modified:
Database changes, target and data-preservation evidence:
Completed functionality:
Checks run, commands, exit codes and actual results:
Checks not run and reasons:
Known issues and remaining risks:
Acceptance criteria and evidence:
Next steps:
Approval gate: stopped, awaiting user approval for the next phase.
```

Never mark a runtime requirement complete from migrations, UI placeholders, design prose, or an unrun test. Never carry forward old database observations as freshly verified facts.
