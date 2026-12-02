# Map-first Explore workspace

Implemented on `/explore`, using the supplied Wanderlog-like reference as the layout brief. The design uses a narrow navigation rail, a search/discovery panel, an ordered route-preview panel and an expansive Leaflet canvas. It keeps the existing Inter typeface, green brand color and supported road-routing workflow.

Design tokens: white panels `#ffffff`, light surface `#f6f8f9`, fine dividers `#e8edef`, green action `#167c68`, dark text `#26352f`, secondary text `#637269`. The map is the dominant visual; other surfaces use restrained outlines and spacing rather than decorative dashboards.

- Desktop (1280px+): rail, place search, route stops and map visible together, with independently scrolling content panels.
- Tablet: search and route share a switchable column alongside the map; full map view is also available.
- Mobile (760px and below): Explore / Route / Map controls switch panels without losing the current in-memory route. Map resizing uses ResizeObserver when panels become visible.
- Search/filter chips use the existing source-place APIs by default, with a separate attraction-catalog selector. Selecting a place reveals details; adding it updates the ordered route and count. Clear/remove controls retain the existing route invalidation behavior.
- Navigation uses actual account, dashboard, saved-place and geographic admin destinations. SVG icons and empty-state landscape artwork are bundled locally; no fake destination photos, ratings or trips were introduced.

The reference's AI chat is represented by functional discovery controls because no AI itinerary endpoint exists. The middle panel is explicitly a **road-route preview**, not a generated/persisted multi-day itinerary. Current stops are transient and reset on reload. Imported source `places` remain distinct from reviewed attractions, as documented in `OSM_GEOJSON_IMPORT.md`; this UI does not silently promote raw source data into planning records. Explicit administrator review is now available through Geographic data > Review imported source places; source selection keys, details and route stops remain separate from attraction identities.

Changed files:

- `resources/views/layouts/planner.blade.php` — dedicated full-viewport shell.
- `resources/views/geographic/planner.blade.php` — new Explore workspace view.
- `resources/views/components/planner-icon.blade.php` — local SVG icon set.
- `resources/css/planner.css` and `resources/css/app.css` — scoped responsive workspace styles/import.
- `resources/js/planner-workspace.js` and `resources/js/app.js` — panel controls and quick category filters.
- `resources/js/maps/discovery.js` — consistent list rows, route counts/empty states and mobile panel transitions.
- `resources/js/maps/map-manager.js` — map resize observation and cleanup.
- `app/Http/Controllers/GeographicController.php` — Explore renders the new workspace view, with the existing data contract.
- `docs/MAP_WORKSPACE_DESIGN.md` — design and verification notes.

The old Explore template is retained as a reference; other marketing, account and administration layouts are unchanged. No database migration, dataset import or provider configuration change is part of this design work.

Browser verification used the existing guarded MySQL fixture environment, never live catalog writes: rendered desktop at 1440px, mobile at 390px, and checked document overflow at 320/390/768/1024/1280/1440px. Actual OSM tiles, clusters/markers, place selection, route-stop addition, live count, mobile map/route switching and clear-stop behavior were observed. No personal geolocation permission was requested. The full route provider workflow has existing automated coverage; this design pass did not claim a new live OSRM or AI result. Screenshots were inspected inline, not saved as deliverable images.

Final checks: production build passed (21 modules); JavaScript 11 tests passed; full PHP 260 tests / 1,144 assertions passed using isolated test storage (21.059 seconds). Geographic interface subset independently passed 20 tests / 242 assertions. Scoped Pint and whitespace checks passed. The first broad run encountered 10 shared import-lock errors; rerunning with a distinct `LARAVEL_STORAGE_PATH` avoided the shared runtime lock without interrupting or modifying it. The temporary fixture browser server was stopped after verification.
