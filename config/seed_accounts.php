<?php

return [
    'admin' => [
        'name' => 'Demo Administrator',
        'email' => env('SEED_ADMIN_EMAIL', 'admin@smarttrip.test'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],
    'traveler' => [
        'name' => 'Demo Traveler',
        'email' => env('SEED_TRAVELER_EMAIL', 'traveler@smarttrip.test'),
        'password' => env('SEED_TRAVELER_PASSWORD'),
    ],
];
