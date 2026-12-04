<?php

return [
    // Boundary for applying a destination's *estimated* local bus rule to an unlabeled trip endpoint.
    'local_bus_estimate_radius_km' => 25,
    // Supported denominations, not an exchange-rate or conversion service.
    'currencies' => [
        'NPR' => 'Nepalese rupee',
        'INR' => 'Indian rupee',
        'USD' => 'US dollar',
        'EUR' => 'Euro',
        'GBP' => 'Pound sterling',
    ],
];
