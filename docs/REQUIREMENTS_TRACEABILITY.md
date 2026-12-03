# Requirements traceability — Phase 1 audit

Source: supplied SRD v1.0 (FR IDs and AT IDs) and `map.docx` (M1–M6 below). Status is based on inspected code and focused tests, not an unobserved full browser journey. **Partial** means a path exists but the complete stated behavior or production data is absent. Historical implementation claims in `PROGRESS.md` are not independent verification.

| Requirement | Status | Current evidence / gap | Planned phase |
| --- | --- | --- | --- |
| FR-001–002 account/profile | Implemented | Breeze auth, traveler profile/default interests/mode; routes and account tests exist. Live email delivery unverified. | Preserve; 8 verify |
| FR-003–005 destination, search, detail | Partial | `GeographicController`, `GeographicCatalogService`, place routes, searchable Explore and detail API/page exist. Current working-tree Explore preview edits are uncommitted; same-page detail behavior needs browser verification. | 3 |
| FR-006 map exploration | Partial | Leaflet discovery, bounded markers, list/marker focus and same-page preview code. Live viewport/provider/browser behavior not certified by unit tests. | 3 |
| FR-007 candidate saving | Partial | `saved_places`, trip stops endpoint and Explore draft selection exist. Trip context/reorder and sync need complete workflow test. | 3 |
| FR-008 trip creation | Partial | `TripDraftRequest`, `TripDraftService`, trip form, searchable location component and geocoding. Draft allows unresolved locations; generation requires resolved start, budget, one mode and eligible destinations. | 2 |
| FR-009 constraints/preferences | Partial | Interests with weights, budget, pace, daily windows and modes are stored. Fixed-time visits are editable after generation; mode choices exceed supported route evidence. | 2, 4, 6 |
| FR-010 preference scoring | Partial | `PreferenceScorer` and `ItineraryGenerator::rankCandidates` participate in generation. Interest match is weighted cosine; factor blend uses fixed weights and already-scaled values, not full SRD SAW normalization/user-overridable criterion weights. Empty interests omit that factor. | 5 |
| FR-011 route estimation | Partial | OSRM route/table service validates geometry/matrix and uses configured `driving` only. Walking/cycle/motorcycle/transit-specific ETA and coverage absent. | 4 |
| FR-012 multi-day generation | Partial | `ItineraryInput` → queued job → `ItineraryGenerator` → `ScheduleOptimizer` → proposal writer. Trip 3 run #2 reached infeasible: no eligible reviewed attraction in Bhaktapur/Dhulikhel; a worker is required. No live end-to-end success for that trip. | 2, 4, 5, 7 |
| FR-013–015 day timeline/map/overview | Partial | Itinerary workspace has day tabs, ordered cards, arrival/departure, leg/cost data and day map. Current road geometry is previewed if saved geometry missing. Full browser/mobile acceptance remains. | 3, 7, 8 |
| FR-016–017 manual edit/validation | Partial | Editor supports drag/keyboard moves, cross-day transfer, optional removal, time locks and proposals validated by scheduler. Editing every activity detail and status is not exposed. | 6 |
| FR-018–019 dynamic replan/preview | Partial | Add and manual edits save inactive proposals; activation is explicit. No complete delay/skip/mode/time-change workflow or explicit before/after change summary found. | 6 |
| FR-020–021 activity status/actual time | Missing UI/workflow | Stop status/visit tables exist, but no traveler action endpoint for completed/skipped/in-progress or actual times was found. | 6 |
| FR-022 estimated budget | Partial | Known admission/dated road fares and unknown-cost handling are in scheduler/writer. Meals/lodging/other costs excluded; missing reviewed rates can block generation. | 5, 7 |
| FR-023–024 actual expenses/calendar | Not implemented as traveler workflow | Schema exists; no corresponding traveler controller/pages found. P1. | Later scope after P0, with approval |
| FR-025 persistence | Partial | Drafts, selections, generations, itinerary versions and edits persist; whole journey and status changes unverified. | 7, 8 |
| FR-026–027 duplicate/export | Not implemented | P1 routes/workflow not found. | Later scope after P0, with approval |
| FR-028–030 admin/import/provenance | Partial | Admin review/import/governance routes, OSM/Wikidata import services and provenance tables exist. Catalog readiness remains sparse for trip 3. Live external-source completeness unverified. | 5 data dependency; 8 verify |
| FR-031–033 sharing/voting/notifications | Deferred | P2; no core implementation claimed. | Separate approved scope |
| M1 trip → plan → map | Partial | Trip generation and itinerary workspace are separate existing screens; failed/infeasible generation blocks entry. | 5, 7 |
| M2 ordered cards, drag, move across days, visited state | Partial | Cards, drag and cross-day buttons exist; completed styling exists, but no traveler mark-visited action found. | 3, 6 |
| M3 Explore attraction focus on map | Partial | List/map selection and preview code exist; browser confirmation needed. | 3 |
| M4 day colors and numbers on cards/markers | Partial | Workspace uses day palette and numbered markers; verify card/marker numbering and day transitions in browser. | 3 |
| M5 Add to trip | Partial | Saved choice and add-to-date actions exist, with separate candidate versus scheduled semantics. | 3, 7 |
| M6 map examples | Reference only | Seven embedded images show a split list/map, compact numbered photo cards, day-colored numbered pins, an in-page place detail, add/added state, recommended-place additions and faded visited cards. Current app has some analogous parts but lacks the visited action and full illustrated interaction. The sample's booking, AI, ratings and third-party branding are not core SRD requirements. | 3, 6 |

Acceptance focus: AT-001–003 trip/score, AT-004 native graph shortest path **not yet met**, AT-005 ordering, AT-006–007 scheduling, AT-008 map sync, AT-009–012 replan and locks, AT-013 unknown fee, AT-014 provider failure, AT-015 ownership, AT-016 mobile. Existing tests cover several isolated paths; Phase 8 must execute the integrated acceptance set.
