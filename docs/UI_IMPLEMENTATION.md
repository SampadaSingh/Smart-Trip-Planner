# UI implementation

Updated 2026-12-01 (Asia/Kathmandu). Geographic UI is implemented and verified in a guarded browser fixture environment using production assets. Actual Leaflet tiles/clusters/selection/fullscreen/road preview, save/edit-reopen and responsive widths passed; permission/outage/queue limitations are tracked in [the Phase 4 geographic report](PHASE_4_GEOGRAPHIC_REPORT.md). Historical Tailwind results remain in `PHASE_4_TAILWIND.md`.

## Design and stack

The application uses Laravel Blade, Tailwind/Vite, Inter and vanilla JavaScript. Geographic work retains the established green/deep-green/sky palette, typography, rounded white surfaces, restrained borders, spacing, notices, buttons and form components. It does not add a frontend framework or a replacement generic dashboard. Design references include `design.md` map/discovery sections at lines 1101–1138, 1305–1313, 1442–1460, 1539–1610, 1651–1673 and 2632–2653.

Public discovery uses `layouts.marketing`; authenticated traveler/admin workflows retain their existing layouts and account/role boundaries. Shared layout heads provide CSRF tokens for same-session JSON writes. Existing navigation initialization is retained when adding lazy-loaded geographic modules.

## Pages and reusable components

| Source | Current behavior |
|---|---|
| `resources/views/geographic/explore.blade.php` | Local catalog search/suggestions, destination/category filters, paginated list, visible-area and nearby actions, selected detail, explicit geocoding and route preview |
| `resources/views/geographic/show.blade.php` | Real database place data, source/freshness, unavailable values, coordinate semantics and traveler save control |
| `resources/views/geographic/saved.blade.php` | Traveler's own saved places using the existing unique pair table |
| `resources/views/components/maps/interactive-map.blade.php` | Reusable responsive canvas, fit/location/fullscreen controls, status and persistent OSM attribution |
| `resources/views/admin/geographic/index.blade.php` | Destination management, bounded import/sync form, dry-run, progress/history/retry and incomplete/duplicate-candidate review |
| `resources/views/admin/geographic/edit.blade.php` | Geographic metadata/curation editing with protected-field explanation |

The discovery list is a usable alternative when JavaScript/map tiles fail. Initial list filters and pagination render on the server; map enhancement is progressive. No fabricated review/photo/fee content is inserted to fill a card.

## JavaScript contracts

- `map-manager.js`: Leaflet 1.9.4 with markercluster 1.5.3; one map per component, tile errors, fit, permission-based location, fullscreen with fallback, resize and teardown. Reinitialization after browser back-forward caching is supported.
- `markers.js`: category markers/tooltips/popups built using safe DOM text, clustering and selected-marker visibility/highlighting. List selections reveal their clustered marker; marker selections drive detail/list selection.
- `discovery.js`: local list/filter/bounds/nearby orchestration, pagination, selected details, explicit submitted Nominatim actions and ordered road route stops. Local map movement never calls Overpass.
- `location-search.js`: URL construction, DOM text helpers and abortable latest-request state to prevent stale responses replacing newer results.
- `route-renderer.js`: bounded validated road GeoJSON rendered as Leaflet polylines with fit/clear behavior. Road distance/duration are labeled separately from straight-line nearby proximity.
- `import-status.js`: bounded authenticated run-status polling with visible errors and completion states.

Map tiles/attribution and actual supported routing profiles come from server configuration. Endpoints are named Laravel routes passed through component data; no hardcoded user IDs or arbitrary outbound provider URLs enter browser requests.

## Accessibility and state handling

Forms have labels, status/error regions and touch-sized controls. Keyboard users can use the place list/details without manipulating the canvas. Selection keeps focus/list state coherent. Geolocation requires an explicit action and permission; denial or unsupported browsers produce an actionable message without continuous tracking. Expand has an accessible pressed state, Escape fallback and Leaflet size recalculation.

Loading, no matching places, missing coordinates/details, offline/provider errors, unreachable roads, shared provider rate limits and missing map tiles have visible messages. Local catalog data remains available during upstream outages. Nearby displays great-circle distance; approximate centers are never called entrances.

Desktop uses list/map columns; narrow layouts stack panels and keep map controls/attribution available. Full native-browser design acceptance should cover 320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920 CSS pixels, focus/keyboard, clusters and selected markers, saved-place ownership, admin edit/reopen, permission denial, tile failure and real route geometry. DOM/Node/build checks alone do not prove these visual/interaction outcomes. See the report for verified widths and remaining gaps.

Actual width check: `/explore` and `/admin/geographic` had no document horizontal overflow at all nine listed widths (18 measurements); map heights were 360/440/490 px across narrow/tablet/desktop breakpoints. Browser source was an isolated MySQL fixture schema, not the application's live user storage. Screenshots were reviewed inline only. Personal geolocation consent, actual tile outage/recovery, exhaustive keyboard review and full queued-import native lifecycle remain unverified; no fixture POI is presented as real imported OSM data.

## Current boundaries

This interface previews geographic routes and saved places only. It does not generate an itinerary, optimize stops, estimate a budget, assign schedules or claim unimplemented recommendations. The original illustrative landing map remains labeled honestly unless replaced with a real map. Public Nominatim autocomplete and automated tile prefetching are absent.
