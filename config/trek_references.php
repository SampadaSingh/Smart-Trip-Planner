<?php

/*
 * Web-sourced trekking package references for `php artisan catalog:import-trek-references`.
 *
 * Only the packages listed here are fetched. The importer reads robots.txt first, skips any path it
 * disallows, honours its Crawl-delay (never faster than delay_ms) and sends an identifying user agent.
 * The site's booking terms (checked 2026-12-21) contain no clause against automated reading; its
 * robots.txt allows the /treks/ pages with a one-second crawl delay. Re-check both before adding pages.
 *
 * linked_route is the slug of the curated route in database/data/nepal_treks.php that the package
 * supplements with published price, accommodation and meals once an administrator verifies it.
 */
return [
    'source' => [
        'key' => 'nepalhimalayanhiker',
        'name' => 'Nepal Himalayan Hiker',
        'base_url' => 'https://www.nepalhimalayanhiker.com',
        'user_agent' => 'SmartTripPlanner-ReferenceImporter/1.0 (trek reference import; respects robots.txt)',
        'delay_ms' => 2000,
        'timeout' => 20,
    ],

    'packages' => [
        'everest-base-camp-trek' => ['path' => '/treks/everest-base-camp-trek', 'linked_route' => 'everest-base-camp'],
        'annapurna-base-camp-trek' => ['path' => '/treks/annapurna-base-camp-trek', 'linked_route' => 'annapurna-base-camp'],
        'annapurna-circuit-trek' => ['path' => '/treks/annapurna-circuit-trek', 'linked_route' => 'annapurna-circuit'],
        'ghorepani-poon-hill-trek' => ['path' => '/treks/ghorepani-poon-hill-trek', 'linked_route' => 'ghorepani-poon-hill'],
        'langtang-valley-trek' => ['path' => '/treks/langtang-valley-trek', 'linked_route' => 'langtang-valley'],
        'manaslu-circuit-trek' => ['path' => '/treks/manaslu-circuit-trek', 'linked_route' => 'manaslu-circuit'],
        'gokyo-ri-trek' => ['path' => '/treks/gokyo-ri-trek', 'linked_route' => 'gokyo-lakes'],
    ],
];
