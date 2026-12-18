<?php

return [
    // Boundary for applying a destination's *estimated* local bus rule to an unlabeled trip endpoint.
    'local_bus_estimate_radius_km' => 25,
    // Catalog attractions belong to cities and towns; a village trip uses attractions within this distance of it.
    'village_attraction_radius_km' => 15,
    // Supported denominations, not an exchange-rate or conversion service.
    'currencies' => [
        'NPR' => 'Nepalese rupee',
        'INR' => 'Indian rupee',
        'USD' => 'US dollar',
        'EUR' => 'Euro',
        'GBP' => 'Pound sterling',
    ],

    /*
     * Provisional attractions: catalog entries that are imported but not yet fully reviewed.
     * When enabled, the generator may schedule them using clearly labelled assumptions so that
     * destinations without reviewed attractions still receive an itinerary. Every assumption is
     * shown to the traveler on the stop and recorded as an assumed expense estimate.
     */
    'provisional_attractions' => [
        'enabled' => (bool) env('PLANNER_ALLOW_PROVISIONAL_ATTRACTIONS', true),
        // Readiness states that may be used provisionally. Rejected, archived, stale and merged entries never are.
        'readiness_states' => ['imported', 'needs_review'],
        // Quality multiplier so reviewed attractions rank ahead of provisional ones.
        'quality_factor' => 0.6,
        // Assumed daily opening window (local time) when reviewed hours are missing.
        'assumed_hours' => ['opens' => '09:00', 'closes' => '17:00', 'timezone' => 'Asia/Kathmandu'],
        'default_visit_minutes' => 90,
        // Matched case-insensitively against the attraction category name.
        'visit_minutes_by_category' => [
            'temple' => 45,
            'religious' => 45,
            'viewpoint' => 60,
            'cave' => 60,
            'museum' => 90,
            'heritage' => 90,
            'lake' => 90,
            'park' => 90,
            'garden' => 90,
            'palace' => 120,
            'square' => 120,
            'wildlife' => 240,
            'conservation' => 240,
        ],
    ],
];
