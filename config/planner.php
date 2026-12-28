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

    // Minutes kept for the midday meal, and the usual hours for it.
    'meal' => ['minutes' => 45, 'from' => '11:00', 'until' => '15:00'],

    /*
     * Long journeys. Every value is a planning estimate: no timetable or bus departure is known to the planner.
     */
    'journey' => [
        // Legs shorter than this are local trips without stops.
        'min_km' => 40,
        // Highway driving between towns averages no more than this, whatever the router assumes for the road class.
        'max_average_kph' => 40,
        // A road route longer than this multiple of the straight line avoids a missing map link, so it is not used.
        'max_route_detour' => 4,
        // A meal stop after each stretch of this length.
        'pause_every_minutes' => 240,
        'pause_minutes' => 30,
        // Shared transport runs between towns; a village beyond one needs a change to a local jeep, bus or taxi.
        'shared_modes' => ['public-bus', 'sumo-jeep'],
        'hub_min_km' => 1.5,
        'hub_max_km' => 40,
        'hub_max_detour' => 1.6,
        'transfer_minutes' => 15,
        'local_distance_factor' => 1.8,
        'local_speed_kph' => 15,
        'local_min_minutes' => 20,
    ],
    // Used for driving when the routing provider has no answer.
    'fallback_route' => ['estimated_speed_kph' => 30, 'distance_factor' => 1.4],
    // Tried in this order when a trip names no usable transport mode.
    'default_modes' => ['public-bus', 'private-car', 'hired-car'],

    /*
     * Days with fewer catalog visits than below_visits get free time and OpenStreetMap suggestions.
     */
    'free_time' => [
        'below_visits' => ['relaxed' => 1, 'balanced' => 2, 'packed' => 2],
        'sights' => ['relaxed' => 1, 'balanced' => 2, 'packed' => 3],
        'sight_minutes' => 60,
        // First block that fits. It then grows in half-hour steps.
        'explore_minutes' => [90, 60, 45, 30],
        'explore_max_minutes' => 180,
    ],
    'surroundings' => [
        // Mapped names that describe a sign, an access point, a closed site or a business instead of somewhere to visit.
        'ignored_names' => '/\\b(warning|danger|dead end|no entry|entrance|exit|parking|ticket|gate|toilet|under ?construction|closed|abandoned|services?|pvt|ltd|company|agency|travels|tours|office|school|college|clinic|hospital|wellness|store|shop|bank)\\b/i',
        'radius_km' => 6,
        'max_sights' => 24,
        'ignored_types' => ['boundary_stone', 'city_gate', 'stone_tap'],
        // Added when the place has a Wikidata entry, the only sign of note the map data carries.
        'notable' => 0.5,
        'weights' => ['attractions' => 0.8, 'viewpoints' => 1.0, 'historic' => 0.9, 'museums' => 0.9, 'religious' => 0.7, 'parks' => 0.6],
        // Interest name pattern => place categories that suit it.
        'interests' => [
            'cultur|herit|histor|relig|spirit|temple|museum' => ['historic', 'museums', 'religious'],
            'natur|photo|view|hik|adventur|wild|landscape' => ['viewpoints', 'parks'],
        ],
    ],

    // Published packages as ranking evidence only: which places go together, usual order and overnight areas.
    'evidence' => ['enabled' => (bool) env('PLANNER_PACKAGE_EVIDENCE', true), 'cache_minutes' => 1440],

    // Seconds. Keep timeout < lease < the retry_after of the "itineraries" queue connection.
    'queue' => [
        'timeout' => 120, 'lease' => 150, 'notice_after' => 30, 'requeue_after' => 600,
        // A queued run whose job is missing gets a new one after this long.
        'lost_job_after' => 60,
        // A run that no worker has picked up by now fails visibly and can be tried again.
        'queue_deadline' => 900,
    ],
    'worker' => [
        // Without a permanent worker, a request starts one that ends when the queue is empty. Meant for local use:
        // in production keep a supervised worker running (see deploy/supervisor) and leave this off.
        'auto_start' => (bool) env('PLANNER_AUTO_WORKER', env('APP_ENV') === 'local'),
        'php' => env('PLANNER_PHP_BINARY'),
        // Seconds since its last sign of life before a worker counts as gone.
        'alive_for' => 30,
    ],
];
