<?php

/* Limits and weights of the itinerary generator. See docs/ITINERARY_GENERATION.md. */
return [
    // Longest city or intercity trip that can be generated, in calendar days.
    'max_days' => max(1, min(60, (int) env('PLANNER_MAX_DAYS', 30))),
    // A long stay is planned in blocks of this many days, each with its own routing matrix.
    'segment_max_days' => 7,
    // The most visits a day may hold. A maximum, never a target.
    'pace_max_visits' => ['relaxed' => 3, 'balanced' => 5, 'packed' => 8],
    // Catalog places considered per destination, and in one trip.
    'candidates_per_destination' => 60,
    'max_candidates' => 300,

    // Weights of the ranking factors. Factors without evidence are left out and the rest rescaled.
    'scoring' => [
        'interest' => 0.50, 'priority' => 0.10, 'quality' => 0.10, 'budget' => 0.10,
        'environment' => 0.05, 'history' => 0.05, 'evidence' => 0.10,
    ],
    // How strongly a place is held back once its interests are already covered (0 = never).
    'interest_spread' => 0.5,

    // A place that does not fit may be swapped for another within this distance.
    'replacement_radius_km' => 10,
    // Schedule checks per generation; after this the planner only simplifies days.
    'max_schedule_checks' => 6000,

    'transfer' => [
        // A leg between towns at least this long gets a day of its own when the trip has room.
        'day_minutes' => 180,
        'max_visits' => 1,
        // Time kept for the destination itself on a one-day trip with a long journey.
        'stay_minutes' => 120,
        // Hours used only when the leg does not fit into the traveller's own daily hours.
        'start' => '05:00',
        'end' => '22:00',
        'max_minutes' => 1380,
    ],

    // Published packages as ranking evidence only: which places go together, usual order and overnight areas.
    'evidence' => ['enabled' => (bool) env('PLANNER_PACKAGE_EVIDENCE', true), 'cache_minutes' => 1440],

    // Seconds. Keep timeout < lease < the retry_after of the "itineraries" queue connection.
    'queue' => ['timeout' => 120, 'lease' => 150, 'notice_after' => 30, 'requeue_after' => 600],
];
